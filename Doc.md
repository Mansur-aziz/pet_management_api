
---

# 🐾 Pet Management API – Documentation

The **Pet Management API** provides endpoints to create, update, retrieve, and delete pet records in the system.
All endpoints require **Basic Authentication** and the `access pet management api` permission.

---

## 🔑 Authentication

All requests must include Basic Auth headers:

```bash
-u admin:admin
```

---

## 📍 Base URL

```
https://practicespace.ddev.site/en/api/pets
```

---

## 📖 Endpoints

### 1. Get All Pets

Retrieve a list of all pets in the system.

**Request**

```http
GET /en/api/pets/all
```

**Response**

```json
{
  "pets": [
    {
      "id": "dummy-pet-001",
      "name": "Buddy",
      "type": "dog",
      "age": 3,
      "shot_record": {
        "rabies": {
          "date": "2024-03-16",
          "next_due": "2025-03-17",
          "veterinarian": "Dr. Smith"
        }
      },
      "photo": "https://example.com/buddy.jpg"
    },
    {
      "id": "dummy-pet-002",
      "name": "Kitty",
      "type": "cat",
      "age": 2,
      "shot_record": {},
      "photo": ""
    }
  ]
}
```

---

### 2. Get Single Pet

Retrieve data for a single pet by **external ID**.

**Request**

```http
GET /en/api/pets/{external_id}
```

**Example**

```bash
curl -X GET "https://practicespace.ddev.site/en/api/pets/dummy-pet-004" \
  -H "Content-Type: application/json" \
  -u admin:admin
```

**Response**

```json
{
  "id": "dummy-pet-004",
  "name": "Fluffy",
  "type": "dog",
  "age": 6,
  "shot_record": {
    "rabies": {
      "date": "2024-03-16",
      "next_due": "2025-03-17",
      "veterinarian": "Dr. Smith"
    }
  },
  "photo": "https://example.com/fluffy.jpg"
}
```

---

### 3. Create or Update Pet(s)

Create a new pet or update an existing one by sending a JSON array.
If a pet with the same `id` (external ID) exists, it will be updated.

**Request**

```bash
curl -X POST "https://practicespace.ddev.site/api/pets" \
  -H "Content-Type: application/json" \
  -u admin:admin \
  -d '[{
    "id": "dummy-pet-004",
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

**Response**

```json
[
  {
    "index": 0,
    "id": "dummy-pet-004",
    "status": "updated",
    "nid": 45
  }
]
```

* **status** can be `created`, `updated`, or `error`.
* **nid** is the Drupal Node ID for internal reference.

---

### 4. Delete Pet

Delete a pet by its external ID.

**Request**

```bash
curl -X DELETE "https://practicespace.ddev.site/api/pets/dummy-pet-001" \
  -H "Content-Type: application/json" \
  -u admin:admin
```

**Response**

```json
{
  "id": "dummy-pet-001",
  "status": "deleted"
}
```

If the pet does not exist:

```json
{
  "id": "dummy-pet-999",
  "status": "not_found",
  "message": "Pet not found"
}
```

---

## ⚠️ Validation & Limits

* Maximum **1000 pets** per POST request.
* Maximum **1000 pet IDs** per bulk delete (if implemented).
* Required fields:

  * `id` (external ID – must be unique)
  * `name`
* `type` must match an existing taxonomy term in vocabulary `pet_type` or it will be auto-created.

---

## ✅ Summary

| Method | Endpoint                     | Description           |
| ------ | ---------------------------- | --------------------- |
| GET    | `/en/api/pets/all`           | Get all pets          |
| GET    | `/en/api/pets/{external_id}` | Get a single pet      |
| POST   | `/api/pets`                  | Create or update pets |
| DELETE | `/api/pets/{external_id}`    | Delete a pet by ID    |

---
