<?php

namespace Drupal\pet_management_api\Plugin\rest\resource;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\Entity\Node;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\ResourceResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Provides a resource to manage pet records.
 *
 * @RestResource(
 *   id = "pet_management",
 *   label = @Translation("Pet Management"),
 *   uri_paths = {
 *     "canonical" = "/api/pets",
 *     "create" = "/api/pets"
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
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    array $serializer_formats,
    LoggerInterface $logger,
    AccountProxyInterface $current_user,
    EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $serializer_formats, $logger);

    $this->currentUser = $current_user;
    $this->entityTypeManager = $entity_type_manager;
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
      $container->get('entity_type.manager')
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
    if (!$this->currentUser->hasPermission('access pet api')) {
      throw new AccessDeniedHttpException();
    }

    $node_storage = $this->entityTypeManager->getStorage('node');

    if ($id) {
      // Get specific pet by external ID.
      $query = $node_storage->getQuery()
        ->condition('type', 'pet')
        ->condition('field_external_id', $id)
        ->accessCheck(FALSE);
      $nids = $query->execute();

      if (empty($nids)) {
        throw new HttpException(404, "Pet with ID $id not found.");
      }

      $pet = $node_storage->load(reset($nids));
      $data = $this->formatPetData($pet);
    }
    else {
      // Get all pets.
      $query = $node_storage->getQuery()
        ->condition('type', 'pet')
        ->accessCheck(FALSE);
      $nids = $query->execute();

      $pets = $node_storage->loadMultiple($nids);
      $data = [];
      foreach ($pets as $pet) {
        $data[] = $this->formatPetData($pet);
      }
    }

    return new ResourceResponse($data, 200);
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
    if (!$this->currentUser->hasPermission('access pet api')) {
      throw new AccessDeniedHttpException();
    }

    if (!is_array($data)) {
      throw new BadRequestHttpException('Request data must be an array.');
    }

    $results = [];
    $node_storage = $this->entityTypeManager->getStorage('node');

    foreach ($data as $pet_data) {
      if (!isset($pet_data['id'])) {
        $results[] = ['error' => 'Pet ID is required'];
        continue;
      }

      $external_id = $pet_data['id'];

      // Check if pet already exists.
      $query = $node_storage->getQuery()
        ->condition('type', 'pet')
        ->condition('field_external_id', $external_id)
        ->accessCheck(FALSE);
      $existing_nids = $query->execute();

      try {
        if (!empty($existing_nids)) {
          // Update existing pet.
          $pet = $node_storage->load(reset($existing_nids));
          $this->updatePetFields($pet, $pet_data);
          $pet->save();
          $results[] = [
            'id' => $external_id,
            'status' => 'updated',
            'nid' => $pet->id(),
          ];
        }
        else {
          // Create new pet.
          $pet = $this->createPetNode($pet_data);
          $pet->save();
          $results[] = [
            'id' => $external_id,
            'status' => 'created',
            'nid' => $pet->id(),
          ];
        }
      }
      catch (EntityStorageException $e) {
        $results[] = [
          'id' => $external_id,
          'error' => 'Failed to save pet: ' . $e->getMessage(),
        ];
      }
    }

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
    if (!$this->currentUser->hasPermission('access pet api')) {
      throw new AccessDeniedHttpException();
    }

    if (!is_array($data) || !isset($data['ids'])) {
      throw new BadRequestHttpException('Request must contain an "ids" array.');
    }

    $results = [];
    $node_storage = $this->entityTypeManager->getStorage('node');

    foreach ($data['ids'] as $external_id) {
      $query = $node_storage->getQuery()
        ->condition('type', 'pet')
        ->condition('field_external_id', $external_id)
        ->accessCheck(FALSE);
      $nids = $query->execute();

      if (!empty($nids)) {
        try {
          $pet = $node_storage->load(reset($nids));
          $pet->delete();
          $results[] = [
            'id' => $external_id,
            'status' => 'deleted',
          ];
        }
        catch (EntityStorageException $e) {
          $results[] = [
            'id' => $external_id,
            'error' => 'Failed to delete pet: ' . $e->getMessage(),
          ];
        }
      }
      else {
        $results[] = [
          'id' => $external_id,
          'error' => 'Pet not found',
        ];
      }
    }

    return new ModifiedResourceResponse($results, 200);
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
    $pet = Node::create([
      'type' => 'pet',
      'title' => $data['name'] ?? 'Unnamed Pet',
      'field_external_id' => $data['id'],
      'field_pet_name' => $data['name'] ?? '',
      'field_pet_type' => $data['type'] ?? '',
      'field_pet_age' => $data['age'] ?? NULL,
      'field_shot_record' => $data['shot_record'] ?? '',
      'field_photo' => $data['photo'] ?? '',
      'status' => 1,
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
      $pet->set('field_pet_type', $data['type']);
    }
    if (isset($data['age'])) {
      $pet->set('field_pet_age', $data['age']);
    }
    if (isset($data['shot_record'])) {
      $pet->set('field_shot_record', $data['shot_record']);
    }
    if (isset($data['photo'])) {
      $pet->set('field_photo', $data['photo']);
    }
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
    return [
      'id' => $pet->get('field_external_id')->value,
      'nid' => $pet->id(),
      'name' => $pet->get('field_pet_name')->value,
      'type' => $pet->get('field_pet_type')->value,
      'age' => $pet->get('field_pet_age')->value,
      'shot_record' => $pet->get('field_shot_record')->value,
      'photo' => $pet->get('field_photo')->value,
    ];
  }

}