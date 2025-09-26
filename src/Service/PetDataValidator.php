<?php

namespace Drupal\pet_management_api\Service;

use Psr\Log\LoggerInterface;

/**
 * Service for validating pet data against schema.
 */
class PetDataValidator {

  /**
   * The logger service.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Valid pet types.
   */
  const VALID_PET_TYPES = ['dog', 'cat', 'bird', 'fish', 'rabbit', 'hamster', 'reptile', 'other'];

  /**
   * Constructs a PetDataValidator object.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(LoggerInterface $logger) {
    $this->logger = $logger;
  }

  /**
   * Validates pet data against the expected schema.
   *
   * @param array $data
   *   The pet data to validate.
   *
   * @return array
   *   Array of validation errors, empty if valid.
   */
  public function validate(array $data) {
    $errors = [];

    // Required fields validation.
    if (empty($data['id'])) {
      $errors[] = 'Field "id" is required and cannot be empty';
    }
    elseif (!is_string($data['id']) || strlen($data['id']) > 255) {
      $errors[] = 'Field "id" must be a string with maximum 255 characters';
    }
    elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $data['id'])) {
      $errors[] = 'Field "id" must contain only alphanumeric characters, hyphens, and underscores';
    }

    if (empty($data['name'])) {
      $errors[] = 'Field "name" is required and cannot be empty';
    }
    elseif (!is_string($data['name']) || strlen($data['name']) > 255) {
      $errors[] = 'Field "name" must be a string with maximum 255 characters';
    }

    // Optional fields validation.
    if (isset($data['type'])) {
      if (!is_string($data['type']) || !in_array(strtolower($data['type']), self::VALID_PET_TYPES)) {
        $errors[] = 'Field "type" must be one of: ' . implode(', ', self::VALID_PET_TYPES);
      }
    }

    if (isset($data['age'])) {
      if (!is_numeric($data['age']) || $data['age'] < 0 || $data['age'] > 100) {
        $errors[] = 'Field "age" must be a number between 0 and 100';
      }
    }

    if (isset($data['shot_record'])) {
      if (!is_string($data['shot_record']) || strlen($data['shot_record']) > 2000) {
        $errors[] = 'Field "shot_record" must be a string with maximum 2000 characters';
      }
    }

    if (isset($data['photo'])) {
      if (!is_string($data['photo']) || strlen($data['photo']) > 2048) {
        $errors[] = 'Field "photo" must be a string with maximum 2048 characters';
      }
      elseif (!empty($data['photo']) && !$this->isValidUrl($data['photo'])) {
        $errors[] = 'Field "photo" must be a valid URL';
      }
    }

    // Check for unexpected fields.
    $allowed_fields = ['id', 'name', 'type', 'age', 'shot_record', 'photo'];
    $unexpected_fields = array_diff(array_keys($data), $allowed_fields);
    if (!empty($unexpected_fields)) {
      $errors[] = 'Unexpected fields found: ' . implode(', ', $unexpected_fields);
    }

    // Log validation results.
    if (!empty($errors)) {
      $this->logger->warning('Pet data validation failed for ID @id: @errors', [
        '@id' => $data['id'] ?? 'unknown',
        '@errors' => implode('; ', $errors),
      ]);
    }

    return $errors;
  }

  /**
   * Validates multiple pet records.
   *
   * @param array $pets
   *   Array of pet data to validate.
   *
   * @return array
   *   Array of validation results keyed by index.
   */
  public function validateBatch(array $pets) {
    $results = [];
    
    foreach ($pets as $index => $pet_data) {
      if (!is_array($pet_data)) {
        $results[$index] = ['Pet data at index ' . $index . ' must be an object/array'];
        continue;
      }
      
      $results[$index] = $this->validate($pet_data);
    }
    
    return $results;
  }

  /**
   * Checks if a string is a valid URL.
   *
   * @param string $url
   *   The URL to validate.
   *
   * @return bool
   *   TRUE if valid, FALSE otherwise.
   */
  protected function isValidUrl($url) {
    return filter_var($url, FILTER_VALIDATE_URL) !== FALSE;
  }

  /**
   * Gets the validation schema as an array.
   *
   * @return array
   *   The schema definition.
   */
  public function getSchema() {
    return [
      'type' => 'object',
      'properties' => [
        'id' => [
          'type' => 'string',
          'maxLength' => 255,
          'pattern' => '^[a-zA-Z0-9_-]+$',
          'description' => 'Unique external identifier',
        ],
        'name' => [
          'type' => 'string',
          'maxLength' => 255,
          'description' => 'Pet name',
        ],
        'type' => [
          'type' => 'string',
          'enum' => self::VALID_PET_TYPES,
          'description' => 'Pet type/species',
        ],
        'age' => [
          'type' => 'integer',
          'minimum' => 0,
          'maximum' => 100,
          'description' => 'Pet age in years',
        ],
        'shot_record' => [
          'type' => 'string',
          'maxLength' => 2000,
          'description' => 'Vaccination and medical history',
        ],
        'photo' => [
          'type' => 'string',
          'maxLength' => 2048,
          'format' => 'uri',
          'description' => 'Photo URL',
        ],
      ],
      'required' => ['id', 'name'],
      'additionalProperties' => FALSE,
    ];
  }

}