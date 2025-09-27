<?php

namespace Drupal\pet_management_api\Plugin\rest\resource;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\Entity\Node;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\ResourceResponse;
use Drupal\pet_management_api\Service\PetDataValidator;
use Drupal\pet_management_api\Service\RateLimiter;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
/**
 * Provides a resource to manage pet records.
 *
 * @RestResource(
 *   id = "pet_management",
 *   label = @Translation("Pet Management"),
 *   uri_paths = {
 *     "canonical" = "/api/pets/{id}",
 *     "create" = "/api/pets",
 *     "https://www.drupal.org/link-relations/create" = "/api/pets"
 *   }
 * )
 */
class PetManagementResource extends ResourceBase {

  /**
   * A current user instance.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The pet data validator service.
   *
   * @var \Drupal\pet_management_api\Service\PetDataValidator
   */
  protected $validator;

  /**
   * The rate limiter service.
   *
   * @var \Drupal\pet_management_api\Service\RateLimiter
   */
  protected $rateLimiter;

  /**
   * Constructs a new PetManagementResource object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param array $serializer_formats
   *   The available serialization formats.
   * @param \Psr\Log\LoggerInterface $logger
   *   A logger instance.
   * @param \Drupal\Core\Session\AccountProxyInterface $current_user
   *   A current user instance.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\pet_management_api\Service\PetDataValidator $validator
   *   The pet data validator service.
   * @param \Drupal\pet_management_api\Service\RateLimiter $rate_limiter
   *   The rate limiter service.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    array $serializer_formats,
    LoggerInterface $logger,
    AccountProxyInterface $current_user,
    EntityTypeManagerInterface $entity_type_manager,
    PetDataValidator $validator,
    RateLimiter $rate_limiter) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $serializer_formats, $logger);

    $this->currentUser = $current_user;
    $this->entityTypeManager = $entity_type_manager;
    $this->validator = $validator;
    $this->rateLimiter = $rate_limiter;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->getParameter('serializer.formats'),
      $container->get('logger.factory')->get('pet_management_api'),
      $container->get('current_user'),
      $container->get('entity_type.manager'),
      $container->get('pet_management_api.validator'),
      $container->get('pet_management_api.rate_limiter')
    );
  }

  /**
   * Responds to GET requests.
   *
   * @param string $id
   *   The external pet ID.
   *
   * @return \Drupal\rest\ResourceResponse
   *   The HTTP response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Throws exception expected.
   */
  public function get($id = NULL) {
    // Check permissions.
    $this->checkPermissions();
    
    // Apply rate limiting.
    $this->rateLimiter->checkLimit();

    $node_storage = $this->entityTypeManager->getStorage('node');

    try {
      if ($id) {
        // Get specific pet by external ID.
        $pet = $this->findPetByExternalId($id);
        if (!$pet) {
          $this->logger->warning('Pet not found with external ID: @id', ['@id' => $id]);
          throw new HttpException(404, "Pet with ID '$id' not found.");
        }
        $data = $this->formatPetData($pet);
        $this->logger->info('Retrieved pet with external ID: @id by user @user', [
          '@id' => $id,
          '@user' => $this->currentUser->id(),
        ]);
      }
      else {
        // Get all pets.
        $query = $node_storage->getQuery()
          ->condition('type', 'pet')
          ->accessCheck(FALSE)
          ->sort('created', 'DESC');
        $nids = $query->execute();

        $pets = $node_storage->loadMultiple($nids);
        $pets_array = [];
        foreach ($pets as $pet) {
          $pets_array[] = $this->formatPetData($pet);
        }
        
        // Wrap in pets array as per requirement
        $data = ['pets' => $pets_array];
        
        $this->logger->info('Retrieved @count pets by user @user', [
          '@count' => count($pets_array),
          '@user' => $this->currentUser->id(),
        ]);
      }

      return new ResourceResponse($data, 200);
    }
    catch (\Exception $e) {
      $this->logger->error('Error retrieving pets: @message', ['@message' => $e->getMessage()]);
      throw new HttpException(500, 'Internal server error occurred while retrieving pets.');
    }
  }

  /**
   * Responds to POST requests.
   *
   * @param array $data
   *   The request data containing pet records.
   *
   * @return \Drupal\rest\ModifiedResourceResponse
   *   The HTTP response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Throws exception expected.
   */
  public function post($data) {
    // Check permissions.
    $this->checkPermissions();
    
    // Apply rate limiting.
    $this->rateLimiter->checkLimit();

    if (!is_array($data)) {
      throw new BadRequestHttpException('Request data must be an array of pet objects.');
    }

    if (count($data) > 1000) {
      throw new BadRequestHttpException('Maximum 1000 pet records allowed per request.');
    }

    if (empty($data)) {
      throw new BadRequestHttpException('Request data cannot be empty.');
    }

    $results = [];
    $node_storage = $this->entityTypeManager->getStorage('node');

    foreach ($data as $index => $pet_data) {
      try {
        // Validate individual pet data.
        $validation_errors = $this->validator->validate($pet_data);
        if (!empty($validation_errors)) {
          $results[] = [
            'index' => $index,
            'id' => $pet_data['id'] ?? 'unknown',
            'status' => 'error',
            'errors' => $validation_errors,
          ];
          continue;
        }

        $external_id = $pet_data['id'];

        // Check if pet already exists.
        $existing_pet = $this->findPetByExternalId($external_id);

        if ($existing_pet) {
          // Update existing pet.
          $this->updatePetFields($existing_pet, $pet_data);
          $existing_pet->save();
          $results[] = [
            'index' => $index,
            'id' => $external_id,
            'status' => 'updated',
            'nid' => $existing_pet->id(),
          ];
          $this->logger->info('Updated pet with external ID: @id', ['@id' => $external_id]);
        }
        else {
          // Create new pet.
          $new_pet = $this->createPetNode($pet_data);
          $new_pet->save();
          $results[] = [
            'index' => $index,
            'id' => $external_id,
            'status' => 'created',
            'nid' => $new_pet->id(),
          ];
          $this->logger->info('Created pet with external ID: @id', ['@id' => $external_id]);
        }
      }
      catch (EntityStorageException $e) {
        $results[] = [
          'index' => $index,
          'id' => $pet_data['id'] ?? 'unknown',
          'status' => 'error',
          'errors' => ['Failed to save pet: ' . $e->getMessage()],
        ];
        $this->logger->error('Storage error for pet @id: @message', [
          '@id' => $pet_data['id'] ?? 'unknown',
          '@message' => $e->getMessage(),
        ]);
      }
      catch (\Exception $e) {
        $results[] = [
          'index' => $index,
          'id' => $pet_data['id'] ?? 'unknown',
          'status' => 'error',
          'errors' => ['Unexpected error: ' . $e->getMessage()],
        ];
        $this->logger->error('Unexpected error for pet @id: @message', [
          '@id' => $pet_data['id'] ?? 'unknown',
          '@message' => $e->getMessage(),
        ]);
      }
    }

    // Count successful operations.
    $successful = count(array_filter($results, function($result) {
      return in_array($result['status'], ['created', 'updated']);
    }));

    $this->logger->info('Processed @total pets, @successful successful by user @user', [
      '@total' => count($results),
      '@successful' => $successful,
      '@user' => $this->currentUser->id(),
    ]);

    return new ModifiedResourceResponse($results, 200);
  }

  /**
   * Responds to DELETE requests.
   *
   * @param array $data
   *   The request data containing pet IDs to delete.
   *
   * @return \Drupal\rest\ModifiedResourceResponse
   *   The HTTP response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Throws exception expected.
   */
  public function delete($data) {
    // Check permissions.
    // $this->checkPermissions();
    
    // Apply rate limiting.
    $this->rateLimiter->checkLimit();

    if (!is_array($data) || !isset($data['pets'])) {
      throw new BadRequestHttpException('Request must contain a "pets" array.');
    }

    if (!is_array($data['pets'])) {
      throw new BadRequestHttpException('The "pets" field must be an array.');
    }

    if (count($data['pets']) > 1000) {
      throw new BadRequestHttpException('Maximum 1000 pet IDs allowed per delete request.');
    }

    $results = [];

    foreach ($data['pets'] as $external_id) {
      try {
        $pet = $this->findPetByExternalId($external_id);
        
        if ($pet) {
          $pet->delete();
          $results[] = [
            'id' => $external_id,
            'status' => 'deleted',
          ];
          $this->logger->info('Deleted pet with external ID: @id', ['@id' => $external_id]);
        }
        else {
          $results[] = [
            'id' => $external_id,
            'status' => 'not_found',
            'message' => 'Pet not found',
          ];
        }
      }
      catch (EntityStorageException $e) {
        $results[] = [
          'id' => $external_id,
          'status' => 'error',
          'message' => 'Failed to delete pet: ' . $e->getMessage(),
        ];
        $this->logger->error('Error deleting pet @id: @message', [
          '@id' => $external_id,
          '@message' => $e->getMessage(),
        ]);
      }
    }

    // Count successful deletions.
    $deleted = count(array_filter($results, function($result) {
      return $result['status'] === 'deleted';
    }));

    $this->logger->info('Processed @total deletion requests, @deleted successful by user @user', [
      '@total' => count($results),
      '@deleted' => $deleted,
      '@user' => $this->currentUser->id(),
    ]);

    return new ModifiedResourceResponse($results, 200);
  }

  /**
   * Checks user permissions.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   */
  protected function checkPermissions() {
    if (!$this->currentUser->hasPermission('access pet management api')) {
      throw new AccessDeniedHttpException('Access denied. You need the "access pet management api" permission.');
    }
  }

  /**
   * Finds a pet by external ID.
   *
   * @param string $external_id
   *   The external ID to search for.
   *
   * @return \Drupal\node\Entity\Node|null
   *   The pet node or NULL if not found.
   */
  protected function findPetByExternalId($external_id) {
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->condition('type', 'pet')
      ->condition('field_external_id', $external_id)
      ->accessCheck(FALSE);
    $nids = $query->execute();

    if (!empty($nids)) {
      return $this->entityTypeManager->getStorage('node')->load(reset($nids));
    }

    return NULL;
  }

  /**
   * Creates a new pet node from data.
   *
   * @param array $data
   *   The pet data.
   *
   * @return \Drupal\node\Entity\Node
   *   The created pet node.
   */
  protected function createPetNode(array $data) {
    if (isset($data['type'])) {
      // Handle taxonomy term: assume type is term name, find term or create.
      $term_name = $data['type'];
      $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
      $terms = $term_storage->loadByProperties(['name' => $term_name, 'vid' => 'pet_type']);
      $term = !empty($terms) ? reset($terms) : Term::create([
            'vid' => 'pet_type',
            'name' => $term_name,
        ])->save();
      }
    // Handle shot_record paragraphs
    if (isset($data['shot_record']) && is_array($data['shot_record'])) {
      // Remove existing paragraphs
  
      $paragraphs = [];
  
      foreach ($data['shot_record'] as $vaccine_name => $record) {
          // Load or create taxonomy term
          $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
              'name' => $vaccine_name,
              'vid' => 'vaccine_types',
          ]);
          if ($terms) {
              $term = reset($terms);
          } else {
              $term = Term::create([
                  'name' => $vaccine_name,
                  'vid' => 'vaccine_types',
              ]);
              $term->save();
          }
          $next_due = new DrupalDateTime($record['date'], new \DateTimeZone('America/New_York')); // Example with a specific timezone
          $vaccination_date = new DrupalDateTime($record['next_due'], new \DateTimeZone('America/New_York')); // Example with a specific timezone
  
          // Create paragraph
          $paragraph = Paragraph::create([
              'type' => 'vaccination_record',
              'field_vaccine_types' => ['target_id' => $term->id()], // <--- Must be term ID
              'field_next_due_date' => $next_due->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT) ?? NULL,
              'field_vaccination_date' => $vaccination_date->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT) ?? NULL,
              'field_veterinarian' => $record['veterinarian'] ?? '',
          ]);
  
          $paragraph->save();
          $paragraphs[] = ['target_id' => $paragraph->id(), 'target_revision_id' => $paragraph->getRevisionId()];
      }
    }
    $pet = Node::create([
      'type' => 'pet',
      'title' => $data['name'],
      'field_external_id' => $data['id'],
      'field_pet_name' => $data['name'] ?? NULL,
      'field_pet_type' => $term->id() ?? NULL,
      'field_pet_age' => $data['age'] ?? NULL,
      'field_vaccination_records' => $paragraphs ?? NULL,
      'field_photo' => $data['photo'] ?? '',
      'status' => 1,
      'uid' => $this->currentUser->id(),
    ]);

    return $pet;
  }

  /**
   * Updates pet node fields from data.
   *
   * @param \Drupal\node\Entity\Node $pet
   *   The pet node to update.
   * @param array $data
   *   The new pet data.
   */
protected function updatePetFields(Node $pet, array $data) {
    if (isset($data['name'])) {
        $pet->set('title', $data['name']);
        $pet->set('field_pet_name', $data['name']);
    }
    if (isset($data['type'])) {
      // Handle taxonomy term: assume type is term name, find term or create.
      $term_name = $data['type'];
      $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
      $terms = $term_storage->loadByProperties(['name' => $term_name, 'vid' => 'pet_type']);
      $term = !empty($terms) ? reset($terms) : Term::create([
          'vid' => 'pet_type',
          'name' => $term_name,
      ])->save();

      $pet->set('field_pet_type', $term->id());
    }
    if (isset($data['age'])) {
        $pet->set('field_pet_age', $data['age']);
    }
    if (isset($data['photo'])) {
        $pet->set('field_photo', $data['photo']);
    }
    // field_vaccination_records
    // Handle shot_record paragraphs
    if (isset($data['shot_record']) && is_array($data['shot_record'])) {
      // Remove existing paragraphs
      $pet->get('field_vaccination_records')->delete();
  
      $paragraphs = [];
  
      foreach ($data['shot_record'] as $vaccine_name => $record) {
          // Load or create taxonomy term
          $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
              'name' => $vaccine_name,
              'vid' => 'vaccine_types',
          ]);
          if ($terms) {
              $term = reset($terms);
          } else {
              $term = Term::create([
                  'name' => $vaccine_name,
                  'vid' => 'vaccine_types',
              ]);
              $term->save();
          }
          $next_due = new DrupalDateTime($record['date'], new \DateTimeZone('America/New_York')); // Example with a specific timezone
          $vaccination_date = new DrupalDateTime($record['next_due'], new \DateTimeZone('America/New_York')); // Example with a specific timezone
  
          // Create paragraph
          $paragraph = Paragraph::create([
              'type' => 'vaccination_record',
              'field_vaccine_types' => ['target_id' => $term->id()], // <--- Must be term ID
              'field_next_due_date' => $next_due->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT) ?? NULL,
              'field_vaccination_date' => $vaccination_date->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT) ?? NULL,
              'field_veterinarian' => $record['veterinarian'] ?? '',
          ]);
  
          $paragraph->save();
          $paragraphs[] = ['target_id' => $paragraph->id(), 'target_revision_id' => $paragraph->getRevisionId()];
      }
  
      $pet->set('field_vaccination_records', $paragraphs);
  }
  

    // Update modification time
    $pet->set('changed', \Drupal::time()->getRequestTime());
}

  /**
   * Formats pet node data for API response.
   *
   * @param \Drupal\node\Entity\Node $pet
   *   The pet node.
   *
   * @return array
   *   Formatted pet data.
   */
  protected function formatPetData(Node $pet) {
      // Fetch vaccination paragraphs
      $shot_record = [];
      if ($pet->hasField('field_vaccination_records') && !$pet->get('field_vaccination_records')->isEmpty()) {
          foreach ($pet->get('field_vaccination_records')->referencedEntities() as $paragraph) {
              $vaccine_type = $paragraph->get('field_vaccine_type')->value;
              $shot_record[$vaccine_type] = [
                  'date' => $paragraph->get('field_vaccination_date')->value,
                  'next_due' => $paragraph->get('field_next_due_date')->value,
                  'veterinarian' => $paragraph->get('field_veterinarian')->value,
              ];
          }
      }
  
      // Get taxonomy term name
      $type_name = null;
      if ($pet->hasField('field_pet_type') && !$pet->get('field_pet_type')->isEmpty()) {
          $term = $pet->get('field_pet_type')->entity;
          $type_name = $term ? $term->getName() : null;
      }
  
      return [
          'id' => $pet->get('field_external_id')->value,
          'name' => $pet->get('field_pet_name')->value,
          'type' => $type_name,
          'age' => $pet->get('field_pet_age')->value ? (int) $pet->get('field_pet_age')->value : null,
          'shot_record' => $shot_record,
          'photo' => $pet->get('field_photo')->value,
      ];
  }

}