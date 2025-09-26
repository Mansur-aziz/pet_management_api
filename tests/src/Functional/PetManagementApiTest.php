<?php

namespace Drupal\Tests\pet_management_api\Functional;

use Drupal\Tests\rest\Functional\ResourceTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use GuzzleHttp\RequestOptions;

/**
 * Tests the Pet Management API REST endpoints.
 *
 * @group pet_management_api
 */
class PetManagementApiTest extends ResourceTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'rest',
    'serialization',
    'basic_auth',
    'pet_management_api',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The REST resource config entity storage.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $resourceConfigStorage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    
    $this->resourceConfigStorage = $this->container->get('entity_type.manager')
      ->getStorage('rest_resource_config');

    // Create a user with API access permissions.
    $this->account = $this->drupalCreateUser([
      'access pet management api',
    ]);

    // Grant anonymous users permission to access the API for testing.
    Role::load(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('access pet management api')
      ->save();

    // Enable the REST resource.
    $this->enableService('pet_management');
  }

  /**
   * Enables the REST service interface for the given resource.
   *
   * @param string $resource_name
   *   The resource name.
   */
  protected function enableService($resource_name) {
    // Enable the pet management REST resource.
    $rest_resource_config = $this->resourceConfigStorage->create([
      'id' => $resource_name,
      'plugin_id' => $resource_name,
      'granularity' => 'resource',
      'configuration' => [
        'methods' => ['GET', 'POST', 'DELETE'],
        'formats' => ['json'],
        'authentication' => ['basic_auth', 'cookie'],
      ],
    ]);
    $rest_resource_config->save();

    $this->rebuildCache();
  }

  /**
   * Tests GET request for all pets (empty result).
   */
  public function testGetAllPetsEmpty() {
    $response = $this->drupalGet('/api/pets', [], [
      'Content-Type' => 'application/json',
    ]);
    
    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    $this->assertIsArray($data);
    $this->assertEmpty($data);
  }

  /**
   * Tests POST request to create pets.
   */
  public function testCreatePets() {
    $pets_data = [
      [
        'id' => 'test-pet-001',
        'name' => 'Fluffy',
        'type' => 'cat',
        'age' => 3,
        'shot_record' => 'Vaccinated 2024-01-15',
        'photo' => 'https://example.com/fluffy.jpg',
      ],
      [
        'id' => 'test-pet-002',
        'name' => 'Rex',
        'type' => 'dog',
        'age' => 5,
      ],
    ];

    $response = $this->drupalPostJSON('/api/pets', $pets_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertCount(2, $data);
    $this->assertEquals('created', $data[0]['status']);
    $this->assertEquals('test-pet-001', $data[0]['id']);
    $this->assertEquals('created', $data[1]['status']);
    $this->assertEquals('test-pet-002', $data[1]['id']);
  }

  /**
   * Tests POST request with validation errors.
   */
  public function testCreatePetsWithValidationErrors() {
    $pets_data = [
      [
        'id' => 'test-pet-003',
        // Missing required name field
        'type' => 'cat',
        'age' => 150, // Invalid age
      ],
      [
        // Missing required id field
        'name' => 'Valid Pet',
        'type' => 'dinosaur', // Invalid type
      ],
    ];

    $response = $this->drupalPostJSON('/api/pets', $pets_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertCount(2, $data);
    $this->assertEquals('error', $data[0]['status']);
    $this->assertArrayHasKey('errors', $data[0]);
    $this->assertEquals('error', $data[1]['status']);
    $this->assertArrayHasKey('errors', $data[1]);
  }

  /**
   * Tests GET request for specific pet.
   */
  public function testGetSpecificPet() {
    // First create a pet
    $pet_data = [
      [
        'id' => 'test-pet-004',
        'name' => 'Buddy',
        'type' => 'dog',
        'age' => 2,
      ],
    ];

    $this->drupalPostJSON('/api/pets', $pet_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    // Then retrieve it
    $response = $this->drupalGet('/api/pets/test-pet-004', [], [
      'Content-Type' => 'application/json',
    ]);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertEquals('test-pet-004', $data['id']);
    $this->assertEquals('Buddy', $data['name']);
    $this->assertEquals('dog', $data['type']);
    $this->assertEquals(2, $data['age']);
  }

  /**
   * Tests GET request for non-existent pet.
   */
  public function testGetNonExistentPet() {
    $response = $this->drupalGet('/api/pets/non-existent-pet', [], [
      'Content-Type' => 'application/json',
    ]);

    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Tests POST request to update existing pets.
   */
  public function testUpdateExistingPets() {
    // First create pets
    $initial_data = [
      [
        'id' => 'test-pet-005',
        'name' => 'Original Name',
        'type' => 'cat',
        'age' => 1,
      ],
    ];

    $this->drupalPostJSON('/api/pets', $initial_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    // Then update them
    $update_data = [
      [
        'id' => 'test-pet-005',
        'name' => 'Updated Name',
        'type' => 'cat',
        'age' => 2,
        'shot_record' => 'Updated vaccination record',
      ],
    ];

    $response = $this->drupalPostJSON('/api/pets', $update_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertEquals('updated', $data[0]['status']);
    $this->assertEquals('test-pet-005', $data[0]['id']);

    // Verify the update
    $get_response = $this->drupalGet('/api/pets/test-pet-005');
    $get_data = json_decode($get_response, TRUE);
    
    $this->assertEquals('Updated Name', $get_data['name']);
    $this->assertEquals(2, $get_data['age']);
    $this->assertEquals('Updated vaccination record', $get_data['shot_record']);
  }

  /**
   * Tests DELETE request to remove pets.
   */
  public function testDeletePets() {
    // First create pets
    $pets_data = [
      [
        'id' => 'test-pet-006',
        'name' => 'Pet to Delete 1',
        'type' => 'cat',
      ],
      [
        'id' => 'test-pet-007',
        'name' => 'Pet to Delete 2',
        'type' => 'dog',
      ],
    ];

    $this->drupalPostJSON('/api/pets', $pets_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    // Then delete them
    $delete_data = [
      'ids' => ['test-pet-006', 'test-pet-007', 'non-existent-pet'],
    ];

    $response = $this->drupalDeleteJSON('/api/pets', $delete_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertCount(3, $data);
    $this->assertEquals('deleted', $data[0]['status']);
    $this->assertEquals('test-pet-006', $data[0]['id']);
    $this->assertEquals('deleted', $data[1]['status']);
    $this->assertEquals('test-pet-007', $data[1]['id']);
    $this->assertEquals('not_found', $data[2]['status']);
    $this->assertEquals('non-existent-pet', $data[2]['id']);

    // Verify pets are deleted
    $get_response = $this->drupalGet('/api/pets/test-pet-006');
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Tests bulk operations with mixed results.
   */
  public function testBulkOperationsMixed() {
    $bulk_data = [];
    
    // Create valid pets
    for ($i = 1; $i <= 5; $i++) {
      $bulk_data[] = [
        'id' => "bulk-pet-{$i}",
        'name' => "Bulk Pet {$i}",
        'type' => 'cat',
        'age' => $i,
      ];
    }
    
    // Add some invalid pets
    $bulk_data[] = [
      'id' => 'invalid-pet-1',
      // Missing name
      'type' => 'cat',
    ];
    
    $bulk_data[] = [
      // Missing id
      'name' => 'Invalid Pet 2',
      'age' => 150, // Invalid age
    ];

    $response = $this->drupalPostJSON('/api/pets', $bulk_data, [
      'Content-Type' => 'application/json',
    ], $this->account);

    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($response, TRUE);
    
    $this->assertCount(7, $data);
    
    // First 5 should be successful
    for ($i = 0; $i < 5; $i++) {
      $this->assertEquals('created', $data[$i]['status']);
    }
    
    // Last 2 should have errors
    $this->assertEquals('error', $data[5]['status']);
    $this->assertEquals('error', $data[6]['status']);
  }

  /**
   * Tests API without authentication (should fail).
   */
  public function testApiWithoutAuthentication() {
    $pets_data = [
      [
        'id' => 'unauthorized-pet',
        'name' => 'Unauthorized Pet',
      ],
    ];

    // Try without authentication
    $response = $this->drupalPostJSON('/api/pets', $pets_data, [
      'Content-Type' => 'application/json',
    ]);

    $this->assertSession()->statusCodeEquals(401);
  }

  /**
   * Helper method to make DELETE requests with JSON data.
   */
  protected function drupalDeleteJSON($path, $data, $headers = [], $account = NULL) {
    if ($account) {
      $this->drupalLogin($account);
    }

    $response = $this->getSession()->getDriver()->getClient()->request('DELETE', $this->buildUrl($path), [
      RequestOptions::JSON => $data,
      RequestOptions::HEADERS => $headers,
    ]);

    return $response->getBody()->getContents();
  }

  /**
   * Helper method to make POST requests with JSON data.
   */
  protected function drupalPostJSON($path, $data, $headers = [], $account = NULL) {
    if ($account) {
      $this->drupalLogin($account);
    }

    $response = $this->getSession()->getDriver()->getClient()->request('POST', $this->buildUrl($path), [
      RequestOptions::JSON => $data,
      RequestOptions::HEADERS => $headers,
    ]);

    return $response->getBody()->getContents();
  }

}