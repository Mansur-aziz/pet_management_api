# Pet Management API

A comprehensive Drupal 10+ module that provides a REST API endpoint for managing pet records with full CRUD operations, JSON schema validation, rate limiting, comprehensive error handling, and an administrative interface.

## Features

### Core Functionality
- **REST API endpoints** at `/api/pets/all` for CRUD operations
- **Bulk operations** supporting 1-1,000 pet records per request
- **Upsert logic** - creates new pets if ID doesn't exist, updates existing ones
- **JSON schema validation** with detailed error messages
- **Rate limiting** with burst, per-minute, and per-hour limits
- **Comprehensive logging** of all API operations
- **Administrative interface** for managing pets and viewing statistics

### API Endpoints

#### GET /api/pets/all
Get all pet records.

**Response:**
```json
[
  {
    "id": "pet-001",
    "nid": 123,
    "name": "Fluffy",
    "type": "cat",
    "age": 3,
    "shot_record": "Vaccinated 2024-01-15",
    "photo": "https://example.com/photo.jpg",
    "created": 1640995200,
    "updated": 1640995200
  }
]
```

#### GET /api/pets/{id}
Get a specific pet by external ID.
 curl -X GET "https://practicespace.ddev.site/api/pets/dummy-pet-002" \   
  -H "Content-Type: application/json" \
  -u admin:admin

#### POST /api/pets
Create or update pet records (bulk operation, 1-1,000 records).

**Request:**
```json
[
  {
    "id": "pet-001",
    "name": "Fluffy",
    "type": "cat",
    "age": 3,
    "shot_record": "Vaccinated 2024-01-15",
    "photo": "https://example.com/photo.jpg"
  }
]
```

**Response:**
```json
[
  {
    "index": 0,
    "id": "pet-001",
    "status": "created",
    "nid": 123
  }
]
```

#### DELETE /api/pets
Delete pet records by IDs.

**Request:**
```
curl -X DELETE "https://practicespace.ddev.site/api/pets/dummy-pet-001" \
  -H "Content-Type: application/json" \
  -u admin:admin


```

#### GET /api/pets/schema
Get the JSON schema for pet data validation.

## Installation

1. **Place the module** in your Drupal `modules/custom/` directory
2. **Enable required core modules:**
   ```bash
   drush en rest serialization basic_auth user node field text options
   ```
3. **Enable the Pet Management API module:**
   ```bash
   drush en pet_management_api
   ```
4. **Clear cache:**
   ```bash
   drush cr
   ```
5. **Import configuration (if needed):**
   ```bash
   drush cim
   ```

## Configuration

### Permissions
Grant the following permissions to appropriate user roles:
- **"Access Pet Management API"** - Required for API access
- **"Administer Pet Management API"** - For admin interface access
- **"View Pet API Logs"** - For viewing API logs

### Rate Limiting
The module implements multi-tier rate limiting:
- **1000 requests per hour**
- **60 requests per minute**  
- **10 requests per 10 seconds** (burst limit)

Administrators and user 1 bypass rate limiting.

### Content Type
The module automatically creates a "Pet" content type with these fields:
- **External ID** (required, unique identifier)
- **Pet Name** (required)
- **Pet Type** (dog, cat, bird, fish, rabbit, hamster, reptile, other)
- **Pet Age** (0-100 years)
- **Shot Record** (vaccination history)
- **Photo URL** (URL to pet photo)

## Usage

### Authentication
The API supports two authentication methods:
- **Basic Authentication**: HTTP Basic Auth
- **Cookie Authentication**: For logged-in Drupal users

### Example API Calls

#### Create/Update Pets
```bash
curl -X POST "https://practicespace.ddev.site/api/pets" \
  -H "Content-Type: application/json" \
  -u admin:admin \
  -d '[{
        "id": "dummy-pet-003",
        "name": "Fluffy new",
        "type": "dog",
        "age": 6,
        "shot_record": {
          "rabies": {
            "date": "2024-03-16",
            "next_due": "2025-03-17",
            "veterinarian": "Dr. Smith new"
          },
          "fvrcp": {
            "date": "2024-02-10",
            "next_due": "2025-02-11",
            "veterinarian": "Dr. Smith"
          }
        },
        "photo": "https://example.com/fluffy.jpg"
      }]'
```

#### Get All Pets
```bash
curl -X GET "https://practicespace.ddev.site/api/pets/all" \
  -H "Content-Type: application/json" \
  -u admin:admin
```

#### Get single Pet
```bash
curl -X GET "https://practicespace.ddev.site/api/pets/dummy-pet-002" \   
  -H "Content-Type: application/json" \
  -u admin:admin
```


#### Delete Pets
```bash
 curl -X DELETE "https://practicespace.ddev.site/api/pets/dummy-pet-001" \
  -H "Content-Type: application/json" \
  -u admin:admin
```

## Administrative Interface

Access the admin interface at `/admin/config/services/pet-management-api` to:
- View pet statistics
- Monitor rate limits
- Access API documentation
- Manage pet records
- View operation logs

## Data Validation

### Required Fields
- `id` (string, max 255 chars, alphanumeric + hyphens/underscores)
- `name` (string, max 255 chars)

### Optional Fields
- `type` (enum: dog, cat, bird, fish, rabbit, hamster, reptile, other)
- `age` (integer, 0-100)
- `shot_record` (string, max 2000 chars)
- `photo` (valid URL, max 2048 chars)

### Validation Features
- **JSON schema validation** with detailed error messages
- **Data type checking** (strings, integers, valid URLs)
- **Field length limits** to prevent database issues
- **Enum validation** for pet types
- **Range validation** for age values
- **Pattern matching** for external IDs

## Error Handling

The API returns appropriate HTTP status codes:
- **200** - Success
- **400** - Bad Request (validation errors)
- **401** - Unauthorized (authentication failed)
- **404** - Not Found (pet not found)
- **429** - Too Many Requests (rate limit exceeded)
- **500** - Internal Server Error

Error responses include detailed messages:
```json
{
  "index": 0,
  "id": "pet-001",
  "status": "error",
  "errors": [
    "Field \"name\" is required and cannot be empty",
    "Field \"age\" must be a number between 0 and 100"
  ]
}
```

## Logging and Monitoring

### Operations Logged
- All API requests (GET, POST, DELETE)
- Rate limit violations
- Validation failures
- Authentication failures
- Database errors

### Log Locations
- Drupal logs: `/admin/reports/dblog`
- Module-specific logs filtered by "pet_management_api"

## Architecture

### Service-Oriented Design
- **PetDataValidator** - JSON schema validation
- **RateLimiter** - Multi-tier rate limiting
- **PetManagementResource** - Main REST resource
- **PetManagementController** - Admin interface

### Database Integration
- Uses Drupal's Entity API (nodes)
- Leverages existing Drupal features (revisions, workflows, permissions)
- External ID mapping separates API IDs from internal node IDs

## Production Readiness

### Performance Considerations
- Bulk operations for efficiency
- Database query optimization
- Proper caching headers
- Rate limiting to prevent abuse

### Security Features
- Permission-based access control
- Input validation and sanitization
- Rate limiting with multiple tiers
- Comprehensive audit logging
- CORS headers for cross-origin requests

### Monitoring and Maintenance
- Rate limit cleanup via cron
- Detailed operational logging  
- Admin dashboard with statistics
- Health check endpoints

## Development

### Extending the API
1. **Add new fields** to the Pet content type
2. **Update validation schema** in `PetDataValidator`
3. **Modify** `createPetNode()` and `updatePetFields()` methods
4. **Update** `formatPetData()` for API responses
5. **Clear cache** and test

### Custom Validation
Extend the `PetDataValidator` service to add custom validation rules:

```php
public function customValidate($data) {
  $errors = $this->validate($data);
  
  // Add custom validation
  if (isset($data['custom_field'])) {
    // Custom validation logic
  }
  
  return $errors;
}
```

### Rate Limit Customization
Modify rate limits in `RateLimiter::LIMITS`:

```php
const LIMITS = [
  'requests_per_hour' => 2000,    // Increase hourly limit
  'requests_per_minute' => 120,   // Increase per-minute limit
  'burst_limit' => 20,            // Increase burst limit
];
```

## Testing

### Manual Testing
Use the provided cURL examples to test all endpoints.

### Automated Testing
The module includes PHPUnit test stubs. Extend them for comprehensive testing:
- Unit tests for validation logic
- Integration tests for API endpoints
- Performance tests for bulk operations

## Requirements

- **Drupal 10+**
- **PHP 8.1+**
- **MySQL 5.7+ or PostgreSQL 10+**

## Support

For issues, feature requests, or contributions:
1. Check existing issues in the project repository
2. Create detailed bug reports with steps to reproduce  
3. Include relevant log entries and error messages
4. Test against a clean Drupal installation when possible

## License

This module is released under the same license as Drupal core (GPL-2.0-or-later).