# Pet Management API

A Drupal 10+ module that provides a REST API endpoint for managing pet records with CRUD operations.

## Features

- REST API endpoint at `/api/pets`
- Support for bulk operations (1-1,000 pet records)
- Create new pets if ID doesn't exist
- Update existing pets if ID already exists
- Delete pets by sending IDs in DELETE request
- Pet content type with fields: id, name, type, age, shot_record, photo

## Installation

1. Place this module in your Drupal `modules/custom/` directory
2. Enable the module: `drush en pet_management_api`
3. Clear cache: `drush cr`

## Configuration

After installation, grant the "Access Pet Management API" permission to the appropriate user roles.

## API Usage

### Authentication
The API supports both basic authentication and cookie authentication.

### Endpoints

#### GET /api/pets
Get all pet records.

Response:
```json
[
  {
    "id": "pet-001",
    "nid": 123,
    "name": "Fluffy",
    "type": "cat",
    "age": 3,
    "shot_record": "Vaccinated 2024-01-15",
    "photo": "/path/to/photo.jpg"
  }
]
```

#### GET /api/pets/{id}
Get a specific pet by external ID.

#### POST /api/pets
Create or update pet records (bulk operation).

Request body:
```json
[
  {
    "id": "pet-001",
    "name": "Fluffy",
    "type": "cat",
    "age": 3,
    "shot_record": "Vaccinated 2024-01-15",
    "photo": "/path/to/photo.jpg"
  },
  {
    "id": "pet-002", 
    "name": "Rex",
    "type": "dog",
    "age": 5,
    "shot_record": "Vaccinated 2024-02-01",
    "photo": "/path/to/rex.jpg"
  }
]
```

Response:
```json
[
  {
    "id": "pet-001",
    "status": "created",
    "nid": 123
  },
  {
    "id": "pet-002",
    "status": "updated",
    "nid": 124
  }
]
```

#### DELETE /api/pets
Delete pet records by IDs.

Request body:
```json
{
  "ids": ["pet-001", "pet-002"]
}
```

Response:
```json
[
  {
    "id": "pet-001",
    "status": "deleted"
  },
  {
    "id": "pet-002",
    "status": "deleted"
  }
]
```

## Pet Fields

- **id** (required): External identifier for the pet
- **name** (required): Pet's name
- **type**: Type of pet (dog, cat, bird, etc.)
- **age**: Age in years
- **shot_record**: Vaccination/shot record information
- **photo**: URL or path to pet photo

## Permissions

- **Access Pet Management API**: Allows users to access the REST API endpoints
- **Administer Pet Management API**: Allows users to administer API settings

## Error Handling

The API returns appropriate HTTP status codes and error messages:
- 200: Success
- 400: Bad Request (invalid data)
- 401: Unauthorized (missing permissions)
- 404: Not Found (pet not found)
- 500: Internal Server Error

## Requirements

- Drupal 10+
- REST module
- Serialization module
- HAL module