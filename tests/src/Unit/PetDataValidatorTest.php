<?php

namespace Drupal\Tests\pet_management_api\Unit;

use Drupal\pet_management_api\Service\PetDataValidator;
use Drupal\Tests\UnitTestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the PetDataValidator service.
 *
 * @coversDefaultClass \Drupal\pet_management_api\Service\PetDataValidator
 * @group pet_management_api
 */
class PetDataValidatorTest extends UnitTestCase {

  /**
   * The pet data validator service.
   *
   * @var \Drupal\pet_management_api\Service\PetDataValidator
   */
  protected $validator;

  /**
   * Mock logger.
   *
   * @var \Psr\Log\LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerInterface::class);
    $this->validator = new PetDataValidator($this->logger);
  }

  /**
   * Tests validation of valid pet data.
   *
   * @covers ::validate
   */
  public function testValidPetData() {
    $data = [
      'id' => 'pet-001',
      'name' => 'Fluffy',
      'type' => 'cat',
      'age' => 3,
      'shot_record' => 'Vaccinated 2024-01-15',
      'photo' => 'https://example.com/photo.jpg',
    ];

    $errors = $this->validator->validate($data);
    $this->assertEmpty($errors, 'Valid pet data should not produce validation errors.');
  }

  /**
   * Tests validation with missing required fields.
   *
   * @covers ::validate
   */
  public function testMissingRequiredFields() {
    $data = [
      'type' => 'cat',
      'age' => 3,
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "id" is required and cannot be empty', $errors);
    $this->assertContains('Field "name" is required and cannot be empty', $errors);
  }

  /**
   * Tests validation with invalid pet type.
   *
   * @covers ::validate
   */
  public function testInvalidPetType() {
    $data = [
      'id' => 'pet-001',
      'name' => 'Test Pet',
      'type' => 'dinosaur',
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "type" must be one of: dog, cat, bird, fish, rabbit, hamster, reptile, other', $errors);
  }

  /**
   * Tests validation with invalid age.
   *
   * @covers ::validate
   */
  public function testInvalidAge() {
    $data = [
      'id' => 'pet-001',
      'name' => 'Test Pet',
      'age' => 150,
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "age" must be a number between 0 and 100', $errors);
  }

  /**
   * Tests validation with invalid external ID format.
   *
   * @covers ::validate
   */
  public function testInvalidIdFormat() {
    $data = [
      'id' => 'pet@001!',
      'name' => 'Test Pet',
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "id" must contain only alphanumeric characters, hyphens, and underscores', $errors);
  }

  /**
   * Tests validation with field length exceeded.
   *
   * @covers ::validate
   */
  public function testFieldLengthValidation() {
    $data = [
      'id' => str_repeat('a', 256), // Exceeds 255 character limit
      'name' => str_repeat('b', 256), // Exceeds 255 character limit
      'shot_record' => str_repeat('c', 2001), // Exceeds 2000 character limit
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "id" must be a string with maximum 255 characters', $errors);
    $this->assertContains('Field "name" must be a string with maximum 255 characters', $errors);
    $this->assertContains('Field "shot_record" must be a string with maximum 2000 characters', $errors);
  }

  /**
   * Tests validation with invalid photo URL.
   *
   * @covers ::validate
   */
  public function testInvalidPhotoUrl() {
    $data = [
      'id' => 'pet-001',
      'name' => 'Test Pet',
      'photo' => 'not-a-valid-url',
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Field "photo" must be a valid URL', $errors);
  }

  /**
   * Tests validation with unexpected fields.
   *
   * @covers ::validate
   */
  public function testUnexpectedFields() {
    $data = [
      'id' => 'pet-001',
      'name' => 'Test Pet',
      'unexpected_field' => 'value',
      'another_field' => 'another_value',
    ];

    $errors = $this->validator->validate($data);
    $this->assertContains('Unexpected fields found: unexpected_field, another_field', $errors);
  }

  /**
   * Tests batch validation.
   *
   * @covers ::validateBatch
   */
  public function testBatchValidation() {
    $pets = [
      [
        'id' => 'pet-001',
        'name' => 'Valid Pet',
      ],
      [
        'id' => 'pet-002',
        // Missing name
      ],
      'invalid-data', // Not an array
    ];

    $results = $this->validator->validateBatch($pets);
    
    $this->assertEmpty($results[0], 'First pet should be valid.');
    $this->assertContains('Field "name" is required and cannot be empty', $results[1]);
    $this->assertContains('Pet data at index 2 must be an object/array', $results[2]);
  }

  /**
   * Tests schema retrieval.
   *
   * @covers ::getSchema
   */
  public function testGetSchema() {
    $schema = $this->validator->getSchema();
    
    $this->assertIsArray($schema);
    $this->assertEquals('object', $schema['type']);
    $this->assertArrayHasKey('properties', $schema);
    $this->assertArrayHasKey('required', $schema);
    $this->assertContains('id', $schema['required']);
    $this->assertContains('name', $schema['required']);
  }

}