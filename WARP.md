# WARP.md

This file provides guidance to WARP (warp.dev) when working with code in this repository.

## Project Overview

This is a comprehensive Drupal 10+ custom module that provides a REST API for managing pet records with full CRUD operations, JSON schema validation, rate limiting, comprehensive error handling, and an administrative interface. The module creates a "Pet" content type and exposes REST endpoints at `/api/pets` for external systems to manage pet data with production-ready features.

## Development Commands

### Module Management
```bash
# Enable the module and dependencies
drush en rest serialization basic_auth user node field text options
drush en pet_management_api

# Clear Drupal cache (required after most changes)
drush cr

# Disable the module for development
drush pmu pet_management_api

# Export configuration changes
drush cex

# Import configuration
drush cim
```

### Database Operations
```bash
# Update database schema after field changes
drush updb

# Rebuild cache and update database
drush cr && drush updb
```

### Testing the API
```bash
# Test GET all pets
curl -X GET "https://practicespace.ddev.site/api/pets" \
  -H "Content-Type: application/json" \
  -u admin:admin

# Test GET specific pet
curl -X GET "https://practicespace.ddev.site/api/pets/122" \
  -H "Content-Type: application/json" \
  -u admin:admin

# Test POST (create/update pets) - bulk operation
curl -X POST "https://practicespace.ddev.site/api/pets" \
  -H "Content-Type: application/json" \
  -u admin:admin \
  -d '[{"id":"test-001","name":"Test Pet","type":"cat","age":2}]'

# Test DELETE pets
curl -X DELETE "https://practicespace.ddev.site/api/pets" \
  -H "Content-Type: application/json" \
  -u admin:admin \
  -d '{"ids":["test-001"]}'

# Get API schema
curl -X GET "https://practicespace.ddev.site/api/pets/schema"
```

## Architecture

### Core Components

**PetManagementResource** (`src/Plugin/rest/resource/PetManagementResource.php`)
- Main REST resource plugin that handles all HTTP methods (GET, POST, DELETE)
- Implements dependency injection with validator and rate limiter services
- Provides bulk operations (up to 1,000 records per request)
- Comprehensive error handling with detailed responses
- Manages pet content type CRUD operations via Drupal's Entity API

**Service Layer** (`src/Service/`)
- **PetDataValidator** - JSON schema validation with detailed error messages
- **RateLimiter** - Multi-tier rate limiting (burst, per-minute, per-hour)

**Administrative Interface** (`src/Controller/PetManagementController.php`)
- Dashboard with pet statistics and rate limit monitoring
- Pet management interface with search and filtering
- API documentation and schema endpoint

**Content Type Configuration** (`config/install/`)
- Defines the "Pet" content type with required fields
- Field configurations include: external_id (required), pet_name, pet_type, pet_age, shot_record, photo
- External ID field serves as the API identifier, separate from Drupal's internal node ID

### Data Flow

1. **Request Processing**: All API requests go through permission checks and rate limiting
2. **Validation**: JSON schema validation with detailed error reporting for each record
3. **External ID Mapping**: The module uses `field_external_id` to map external system IDs to Drupal node IDs
4. **Upsert Logic**: POST requests check if external_id exists - updates if found, creates if not
5. **Bulk Processing**: Each record in bulk operations is processed individually with success/failure tracking
6. **Response Formatting**: Standardized response format with operation results and error details

### Enhanced Features

**JSON Schema Validation**
- Required field validation (id, name)
- Data type validation (strings, integers, URLs)
- Field length limits and pattern matching
- Enum validation for pet types
- Custom error messages for each validation rule

**Rate Limiting**
- 1000 requests per hour
- 60 requests per minute  
- 10 requests per 10 seconds (burst limit)
- Bypassed for administrators
- Redis-ready architecture for scaling

**Comprehensive Logging**
- All API operations logged with context
- Rate limit violations tracked
- Validation failures recorded
- Database errors captured
- User activity monitoring

## Module Structure

- `pet_management_api.info.yml` - Module metadata and dependencies
- `pet_management_api.module` - Hooks and utility functions  
- `pet_management_api.services.yml` - Service container definitions
- `pet_management_api.permissions.yml` - Permission definitions
- `pet_management_api.routing.yml` - Admin routes and schema endpoint
- `pet_management_api.libraries.yml` - CSS/JS asset definitions
- `src/Plugin/rest/resource/` - REST resource plugin
- `src/Service/` - Validation and rate limiting services
- `src/Controller/` - Administrative interface controllers
- `config/install/` - Exportable configuration for content type and fields
- `css/` - Administrative interface styling
- `js/` - Administrative interface JavaScript

## Development Notes

### Adding New Fields
1. Add field storage and instance configuration files to `config/install/`
2. Update validation schema in `PetDataValidator::validate()`
3. Update `createPetNode()` and `updatePetFields()` methods in PetManagementResource
4. Update `formatPetData()` method to include new field in API responses
5. Update `getSchema()` method to include the new field in the schema
6. Run `drush cr && drush updb` after changes

### Extending Validation
The `PetDataValidator` service provides comprehensive validation:
- Required field checking
- Data type validation
- Pattern matching (for external IDs)
- URL validation (for photo fields)
- Length limits for all string fields
- Custom business logic validation

### Rate Limiting Configuration
Rate limits are configured in `RateLimiter::LIMITS`:
```php
const LIMITS = [
  'requests_per_hour' => 1000,
  'requests_per_minute' => 60,
  'burst_limit' => 10,
];
```

### Authentication Methods
The API supports two authentication methods configured in REST resource config:
- Basic authentication: Standard HTTP basic auth
- Cookie authentication: For logged-in Drupal users

### Error Handling Strategy
The resource implements comprehensive error handling:
- HTTP exception throwing with appropriate status codes
- Individual record validation in bulk operations
- Detailed error messages for validation failures
- Database exception handling with user-friendly messages
- Rate limiting with informative headers

### Production Considerations
- Bulk operations support partial success scenarios
- Rate limiting prevents API abuse
- Comprehensive logging for monitoring and debugging
- Administrative interface for operational oversight
- Schema endpoint for API documentation and client generation
- CORS support for cross-origin requests