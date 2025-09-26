#!/bin/bash

# Pet Management API Test Script
# This script tests all API endpoints with various scenarios

BASE_URL="http://your-drupal-site.local"
API_URL="${BASE_URL}/api/pets"
USERNAME="your-username"
PASSWORD="your-password"
AUTH="${USERNAME}:${PASSWORD}"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

print_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

# Function to test API endpoint
test_endpoint() {
    local method=$1
    local url=$2
    local data=$3
    local expected_status=$4
    local description=$5
    
    print_status "Testing: $description"
    
    if [ -n "$data" ]; then
        response=$(curl -s -w "\n%{http_code}" -X "$method" -u "$AUTH" \
                   -H "Content-Type: application/json" \
                   -d "$data" "$url")
    else
        response=$(curl -s -w "\n%{http_code}" -X "$method" -u "$AUTH" \
                   -H "Content-Type: application/json" "$url")
    fi
    
    # Split response and status code
    response_body=$(echo "$response" | head -n -1)
    status_code=$(echo "$response" | tail -n 1)
    
    if [ "$status_code" -eq "$expected_status" ]; then
        print_success "Status: $status_code (Expected: $expected_status)"
        echo "Response: $response_body" | jq . 2>/dev/null || echo "Response: $response_body"
    else
        print_error "Status: $status_code (Expected: $expected_status)"
        echo "Response: $response_body"
    fi
    
    echo "----------------------------------------"
}

# Test GET schema endpoint
test_schema() {
    print_status "Testing API Schema Endpoint"
    response=$(curl -s "${API_URL}/schema")
    echo "$response" | jq . 2>/dev/null || echo "$response"
    echo "----------------------------------------"
}

# Main testing sequence
echo "=========================================="
echo "Pet Management API Comprehensive Test"
echo "=========================================="

# Test 1: Get API Schema
test_schema

# Test 2: Get all pets (initially empty)
test_endpoint "GET" "$API_URL" "" 200 "Get all pets (empty)"

# Test 3: Get specific pet (non-existent)
test_endpoint "GET" "${API_URL}/non-existent-pet" "" 404 "Get non-existent pet"

# Test 4: Create valid pets
create_data='[
  {
    "id": "test-pet-001",
    "name": "Fluffy",
    "type": "cat",
    "age": 3,
    "shot_record": "Vaccinated 2024-01-15",
    "photo": "https://example.com/fluffy.jpg"
  },
  {
    "id": "test-pet-002",
    "name": "Rex",
    "type": "dog",
    "age": 5
  }
]'
test_endpoint "POST" "$API_URL" "$create_data" 200 "Create valid pets"

# Test 5: Get all pets (should have 2 pets now)
test_endpoint "GET" "$API_URL" "" 200 "Get all pets (with data)"

# Test 6: Get specific pet
test_endpoint "GET" "${API_URL}/test-pet-001" "" 200 "Get specific pet"

# Test 7: Update existing pet
update_data='[
  {
    "id": "test-pet-001",
    "name": "Fluffy Updated",
    "type": "cat",
    "age": 4,
    "shot_record": "Updated vaccination record"
  }
]'
test_endpoint "POST" "$API_URL" "$update_data" 200 "Update existing pet"

# Test 8: Create pets with validation errors
invalid_data='[
  {
    "id": "invalid-pet-001",
    "name": "",
    "type": "dinosaur",
    "age": 150
  },
  {
    "name": "Missing ID Pet",
    "type": "cat"
  }
]'
test_endpoint "POST" "$API_URL" "$invalid_data" 200 "Create pets with validation errors"

# Test 9: Bulk create (valid mix)
bulk_data='[
  {
    "id": "bulk-pet-001",
    "name": "Bulk Pet 1",
    "type": "cat",
    "age": 1
  },
  {
    "id": "bulk-pet-002",
    "name": "Bulk Pet 2",
    "type": "dog",
    "age": 2
  },
  {
    "id": "bulk-pet-003",
    "name": "Bulk Pet 3",
    "type": "bird",
    "age": 1
  }
]'
test_endpoint "POST" "$API_URL" "$bulk_data" 200 "Bulk create pets"

# Test 10: Delete pets
delete_data='{"ids": ["test-pet-002", "bulk-pet-001", "bulk-pet-002", "non-existent-pet"]}'
test_endpoint "DELETE" "$API_URL" "$delete_data" 200 "Delete pets (mixed results)"

# Test 11: Verify deletions
test_endpoint "GET" "${API_URL}/test-pet-002" "" 404 "Verify pet deletion"

# Test 12: Get final state
test_endpoint "GET" "$API_URL" "" 200 "Get final pet list"

# Test 13: Test without authentication
print_status "Testing without authentication"
response=$(curl -s -w "\n%{http_code}" -X "GET" \
           -H "Content-Type: application/json" "$API_URL")
status_code=$(echo "$response" | tail -n 1)

if [ "$status_code" -eq 401 ]; then
    print_success "Authentication required (Status: 401)"
else
    print_error "Expected 401 but got: $status_code"
fi
echo "----------------------------------------"

# Test 14: Test rate limiting (if configured)
print_status "Testing rate limiting (making 15 rapid requests)"
for i in {1..15}; do
    response=$(curl -s -w "%{http_code}" -X "GET" -u "$AUTH" \
               -H "Content-Type: application/json" "$API_URL")
    if [ "$response" -eq 429 ]; then
        print_warning "Rate limit triggered on request $i"
        break
    elif [ "$i" -eq 15 ]; then
        print_success "All 15 requests completed (rate limit not triggered)"
    fi
done
echo "----------------------------------------"

# Test 15: Test malformed JSON
print_status "Testing malformed JSON"
malformed_data='{"id": "malformed-pet", "name": "Test"'  # Missing closing brace
response=$(curl -s -w "\n%{http_code}" -X "POST" -u "$AUTH" \
           -H "Content-Type: application/json" \
           -d "$malformed_data" "$API_URL")
status_code=$(echo "$response" | tail -n 1)

if [ "$status_code" -eq 400 ]; then
    print_success "Malformed JSON rejected (Status: 400)"
else
    print_warning "Expected 400 but got: $status_code"
fi
echo "----------------------------------------"

echo "=========================================="
echo "API Testing Complete!"
echo "=========================================="

# Cleanup test data
print_status "Cleaning up test data..."
cleanup_data='{"ids": ["test-pet-001", "bulk-pet-003", "invalid-pet-001"]}'
curl -s -X "DELETE" -u "$AUTH" \
     -H "Content-Type: application/json" \
     -d "$cleanup_data" "$API_URL" > /dev/null

print_success "Test cleanup completed"