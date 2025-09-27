<?php

namespace Drupal\pet_management_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\pet_management_api\Service\RateLimiter;
use Drupal\pet_management_api\Service\PetDataValidator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Url;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

/**
 * Controller for Pet Management API administrative pages.
 */
class PetManagementController extends ControllerBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The rate limiter service.
   *
   * @var \Drupal\pet_management_api\Service\RateLimiter
   */
  protected $rateLimiter;

  /**
   * The validator service.
   *
   * @var \Drupal\pet_management_api\Service\PetDataValidator
   */
  protected $validator;

  /**
   * Constructs a PetManagementController object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\pet_management_api\Service\RateLimiter $rate_limiter
   *   The rate limiter service.
   * @param \Drupal\pet_management_api\Service\PetDataValidator $validator
   *   The validator service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, RateLimiter $rate_limiter, PetDataValidator $validator) {
    $this->entityTypeManager = $entity_type_manager;
    $this->rateLimiter = $rate_limiter;
    $this->validator = $validator;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('pet_management_api.rate_limiter'),
      $container->get('pet_management_api.validator')
    );
  }

  /**
   * Admin overview page.
   *
   * @return array
   *   Render array for the page.
   */
  public function adminOverview() {
    // Get pet statistics.
    $node_storage = $this->entityTypeManager->getStorage('node');
    $query = $node_storage->getQuery()
      ->condition('type', 'pet')
      ->accessCheck(FALSE);
    $total_pets = $query->count()->execute();

    // Get pets created in the last 24 hours.
    $yesterday = time() - 86400;
    $recent_query = $node_storage->getQuery()
      ->condition('type', 'pet')
      ->condition('created', $yesterday, '>')
      ->accessCheck(FALSE);
    $recent_pets = $recent_query->count()->execute();

    // Get rate limit status for current user.
    $rate_status = $this->rateLimiter->getStatus();

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['pet-management-admin']],
    ];

    // Statistics section.
    $build['stats'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Pet Statistics'),
      '#collapsible' => FALSE,
      'content' => [
        '#markup' => $this->t(
          '<div class="pet-stats">
            <div class="stat-item">
              <h3>@total</h3>
              <p>Total Pets</p>
            </div>
            <div class="stat-item">
              <h3>@recent</h3>
              <p>Added in Last 24 Hours</p>
            </div>
          </div>',
          ['@total' => $total_pets, '@recent' => $recent_pets]
        ),
      ],
    ];

    // Rate limiting section.
    $build['rate_limits'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Current Rate Limits'),
      '#collapsible' => FALSE,
      'content' => [
        '#markup' => $this->t(
          '<div class="rate-limits">
            <p><strong>Hourly:</strong> @hour_used / @hour_limit (@hour_remaining remaining)</p>
            <p><strong>Per Minute:</strong> @minute_used / @minute_limit (@minute_remaining remaining)</p>
            <p><strong>Burst:</strong> @burst_used / @burst_limit (@burst_remaining remaining)</p>
          </div>',
          [
            '@hour_used' => $rate_status['current_usage']['hour'],
            '@hour_limit' => $rate_status['limits']['requests_per_hour'],
            '@hour_remaining' => $rate_status['remaining']['hour'],
            '@minute_used' => $rate_status['current_usage']['minute'],
            '@minute_limit' => $rate_status['limits']['requests_per_minute'],
            '@minute_remaining' => $rate_status['remaining']['minute'],
            '@burst_used' => $rate_status['current_usage']['burst'],
            '@burst_limit' => $rate_status['limits']['burst_limit'],
            '@burst_remaining' => $rate_status['remaining']['burst'],
          ]
        ),
      ],
    ];

    // API documentation section.
    $build['api_docs'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('API Documentation'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      'content' => [
        '#markup' => $this->t(
          '<div class="api-docs">
            <h4>Endpoints:</h4>
            <ul>
              <li><strong>GET /api/pets</strong> - Get all pets</li>
              <li><strong>GET /api/pets/{id}</strong> - Get specific pet by external ID</li>
              <li><strong>POST /api/pets</strong> - Create/update pets (bulk operation, 1-1000 records)</li>
              <li><strong>DELETE /api/pets</strong> - Delete pets by IDs</li>
            </ul>
            <h4>Authentication:</h4>
            <p>Supports Basic Auth and Cookie authentication. Users need the "access pet management api" permission.</p>
            <h4>Rate Limits:</h4>
            <ul>
              <li>1000 requests per hour</li>
              <li>60 requests per minute</li>
              <li>10 requests per 10 seconds (burst limit)</li>
            </ul>
          </div>'
        ),
      ],
    ];

    // Pet list management.
    $build['pet_list'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Pet Management'),
      'list' => [
        '#type' => 'link',
        '#title' => $this->t('View All Pets'),
        '#url' => Url::fromRoute('system.admin_content', [], ['query' => ['type' => 'pet']]),
        '#attributes' => ['class' => ['button']],
      ],
    ];

    // Add custom CSS.
    $build['#attached']['library'][] = 'pet_management_api/admin';

    return $build;
  }

  /**
   * Pet list page with search and filtering.
   *
   * @return array
   *   Render array for the page.
   */
  public function petList() {
    $node_storage = $this->entityTypeManager->getStorage('node');
    
    // Get pets with paging.
    $query = $node_storage->getQuery()
      ->condition('type', 'pet')
      ->accessCheck(FALSE)
      ->sort('created', 'DESC')
      ->pager(25);
    
    $nids = $query->execute();
    $pets = $node_storage->loadMultiple($nids);

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['pet-list-admin']],
    ];

    // Build table.
    $header = [
      $this->t('External ID'),
      $this->t('Name'),
      $this->t('Type'),
      $this->t('Age'),
      $this->t('Created'),
      $this->t('Operations'),
    ];

    $rows = [];
    foreach ($pets as $pet) {
      $rows[] = [
        $pet->get('field_external_id')->value,
        $pet->get('field_pet_name')->value,
        $pet->get('field_pet_type')->value,
        $pet->get('field_pet_age')->value ?: $this->t('Unknown'),
        \Drupal::service('date.formatter')->format($pet->getCreatedTime(), 'short'),
        [
          'data' => [
            '#type' => 'operations',
            '#links' => [
              'view' => [
                'title' => $this->t('View'),
                'url' => $pet->toUrl(),
              ],
              'edit' => [
                'title' => $this->t('Edit'),
                'url' => $pet->toUrl('edit-form'),
              ],
              'delete' => [
                'title' => $this->t('Delete'),
                'url' => $pet->toUrl('delete-form'),
              ],
            ],
          ],
        ],
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No pets found.'),
    ];

    $build['pager'] = [
      '#type' => 'pager',
    ];

    return $build;
  }

  /**
   * Pets collection API endpoint.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with all pets.
   */
  public function petsCollection() {
    // Check permissions - temporarily disabled for debugging.
    // if (!$this->currentUser()->hasPermission('access pet management api')) {
    //   return new JsonResponse(['error' => 'Access denied'], 403);
    // }
    
    // Apply rate limiting.
    try {
      $this->rateLimiter->checkLimit();
    } 
    catch (\Exception $e) {
      return new JsonResponse(['error' => 'Rate limit exceeded'], 429);
    }

    $node_storage = $this->entityTypeManager->getStorage('node');

    try {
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

      \Drupal::logger('pet_management_api')->info('Retrieved @count pets by user @user', [
        '@count' => count($pets_array),
        '@user' => $this->currentUser()->id(),
      ]);

      return new JsonResponse($data, 200, [
        'Content-Type' => 'application/json',
        'Access-Control-Allow-Origin' => '*',
      ]);
    }
    catch (\Exception $e) {
      \Drupal::logger('pet_management_api')->error('Error retrieving pets: @message', ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'Internal server error occurred while retrieving pets'], 500);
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
    $shot_record = [];
  
    // Handle vaccination paragraphs
    if (!$pet->get('field_vaccination_records')->isEmpty()) {
      foreach ($pet->get('field_vaccination_records')->referencedEntities() as $paragraph) {
        if ($paragraph instanceof Paragraph && $paragraph->bundle() === 'vaccination_record') {

          $vaccine_term_reference_field = $paragraph->get('field_vaccine_types');
          $vaccine_term_id = $vaccine_term_reference_field->target_id;
          $vaccine_term = Term::load($vaccine_term_id);
          if ($vaccine_term) {
            $vaccine_term_name = $vaccine_term->getName(); // Or $vaccine_term->label() for a more generic approach.
          }
          $vaccine_type = $vaccine_term_name ?? 'unknown';


  
          // If there are multiple records for the same vaccine type, keep them all.
          $shot_record[$vaccine_type][] = [
            'date' => $paragraph->get('field_vaccination_date')->value ?? null,
            'next_due' => $paragraph->get('field_next_due_date')->value ?? null,
            'veterinarian' => $paragraph->get('field_veterinarian')->value ?? null,
          ];
        }
      }
    }
  
    // Handle taxonomy for pet type
    $pet_type = null;
    if (!$pet->get('field_pet_type')->isEmpty()) {
      $terms = $pet->get('field_pet_type')->referencedEntities();
      $pet_type = array_map(fn($term) => $term->label(), $terms);
      // If only one type, return string instead of array
      $pet_type = count($pet_type) === 1 ? reset($pet_type) : $pet_type;
    }
  
    // Return formatted data
    return [
      'id' => $pet->get('field_external_id')->value,
      'name' => $pet->get('field_pet_name')->value,
      'type' => $pet_type,
      'age' => $pet->get('field_pet_age')->value ? (int) $pet->get('field_pet_age')->value : null,
      'shot_record' => $shot_record,
      'photo' => $pet->get('field_photo')->value,
    ];
  }

  /**
   * API schema endpoint.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the schema.
   */
  public function apiSchema() {
    $schema = $this->validator->getSchema();
    
    $response = [
      'title' => 'Pet Management API Schema',
      'description' => 'JSON schema for validating pet data in the Pet Management API',
      'version' => '1.0',
      'schema' => $schema,
      'examples' => [
        'single_pet' => [
          'id' => 'pet-001',
          'name' => 'Fluffy',
          'type' => 'cat',
          'age' => 3,
          'shot_record' => 'Vaccinated on 2024-01-15',
          'photo' => 'https://example.com/photos/fluffy.jpg',
        ],
        'bulk_create' => [
          [
            'id' => 'pet-002',
            'name' => 'Rex',
            'type' => 'dog',
            'age' => 5,
          ],
          [
            'id' => 'pet-003',
            'name' => 'Tweety',
            'type' => 'bird',
            'age' => 1,
          ],
        ],
        'bulk_delete' => [
          'ids' => ['pet-001', 'pet-002', 'pet-003'],
        ],
      ],
    ];

    return new JsonResponse($response, 200, [
      'Content-Type' => 'application/json',
      'Access-Control-Allow-Origin' => '*',
    ]);
  }

}