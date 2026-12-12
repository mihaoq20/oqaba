# Oqaba API — Technical Documentation

**Base URL:** `http://localhost:8000/api/v1`
**Auth:** Bearer token (Sanctum)
**Content-Type:** `application/json`

---

## Authentication

### Register

```
POST /api/v1/auth/register
```

**Request:**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "secret123",
  "referral_code": "ABC123"
}
```

**Response (201):**
```json
{
  "data": {
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com", "balance": 0 },
    "token": "1|abc123def456..."
  }
}
```

### Login

```
POST /api/v1/auth/login
```

**Request:**
```json
{ "email": "john@example.com", "password": "secret123" }
```

**Response (200):** Same shape as register.

### Get Current User

```
GET /api/v1/auth/me
Authorization: Bearer <token>
```

### Logout

```
DELETE /api/v1/auth/logout
Authorization: Bearer <token>
```

---

## Catalog

### List Categories

```
GET /api/v1/catalog/categories
```

**Response (200):**
```json
{
  "data": [
    { "id": 1, "name": "Electronics", "slug": "electronics", "brand": { "id": 1, "name": "Brand A", "slug": "brand-a" } }
  ]
}
```

### List Brands

```
GET /api/v1/catalog/brands
```

---

## Products

### List Products

```
GET /api/v1/products?search=phone&category=electronics&sort=price_asc&per_page=20&page=1
```

**Query Params:**
| Param | Type | Default | Description |
|-------|------|---------|-------------|
| `search` | string | — | Search by name/description |
| `category` | string | — | Filter by category slug |
| `brand` | string | — | Filter by brand slug |
| `sort` | enum | `newest` | `newest`, `price_asc`, `price_desc`, `name` |
| `per_page` | int | 12 | Items per page (max 100) |
| `page` | int | 1 | Page number |

**Response (200):**
```json
{
  "data": [
    {
      "id": 1,
      "name": "iPhone 15",
      "slug": "iphone-15",
      "price": 15000000,
      "discount_price": 14000000,
      "stock": 50,
      "sku": "IP15-BLK",
      "category": { "id": 1, "name": "Electronics", "slug": "electronics" },
      "images": [{ "id": 1, "url": "/storage/products/iphone15.jpg" }]
    }
  ],
  "meta": { "current_page": 1, "last_page": 5, "per_page": 20, "total": 100 }
}
```

### Get Product

```
GET /api/v1/products/{id}
```

---

## Cart (Authenticated)

### Get Cart

```
GET /api/v1/cart
Authorization: Bearer <token>
```

### Add to Cart

```
POST /api/v1/cart
Authorization: Bearer <token>
```

**Request:**
```json
{ "product_id": 1, "quantity": 2 }
```

### Update Cart Item

```
PATCH /api/v1/cart/{itemId}
Authorization: Bearer <token>
```

**Request:**
```json
{ "quantity": 3 }
```

### Remove from Cart

```
DELETE /api/v1/cart/{itemId}
Authorization: Bearer <token>
```

---

## Checkout (Authenticated)

### Place Order

```
POST /api/v1/checkout
Authorization: Bearer <token>
```

**Request:**
```json
{
  "payment_method": "balance",
  "shipping_address": "Tehran, Iran"
}
```

**Response (201):**
```json
{
  "data": {
    "id": 1,
    "order_number": "ORD-2026-000001",
    "total_amount": 28000000,
    "discount_amount": 0,
    "final_amount": 28000000,
    "status": "pending",
    "payment_method": "balance",
    "payment_status": "paid",
    "items": [
      { "id": 1, "product_id": 1, "quantity": 2, "price": 14000000, "total_price": 28000000 }
    ]
  }
}
```

---

## Orders (Authenticated)

### List Orders

```
GET /api/v1/orders?per_page=10&page=1
Authorization: Bearer <token>
```

### Get Order

```
GET /api/v1/orders/{id}
Authorization: Bearer <token>
```

---

## Referral (Authenticated)

### Get Referral Dashboard

```
GET /api/v1/referral
Authorization: Bearer <token>
```

**Response (200):**
```json
{
  "data": {
    "code": "ABC123",
    "link": "https://oqaba.ir/register?ref=ABC123",
    "stats": {
      "total_referred": 5,
      "completed": 3,
      "rewards_count": 10,
      "rewards_total": 1500000
    },
    "referred": [
      { "name": "Jane", "created_at": "2026-01-15T10:30:00Z", "has_purchased": true }
    ],
    "rewards": [
      { "id": 1, "type": "pair", "amount": 1800000, "status": "completed" }
    ]
  }
}
```

---

## Rewards (Authenticated)

### List Rewards

```
GET /api/v1/rewards?type=pair&status=completed&per_page=20&page=1
Authorization: Bearer <token>
```

### Reward Summary

```
GET /api/v1/rewards/summary
Authorization: Bearer <token>
```

**Response (200):**
```json
{
  "data": {
    "total": 5000000,
    "completed": 4500000,
    "pending": 500000,
    "by_type": {
      "pair": { "total": 3000000, "count": 5 },
      "balance": { "total": 1500000, "count": 3 },
      "sponsor": { "total": 500000, "count": 2 }
    }
  }
}
```

---

## Profile (Authenticated)

### Get Profile

```
GET /api/v1/profile
Authorization: Bearer <token>
```

### Update Profile

```
PATCH /api/v1/profile
Authorization: Bearer <token>
```

**Request:**
```json
{ "name": "New Name", "phone": "+989123456789" }
```

### Delete Account

```
DELETE /api/v1/profile
Authorization: Bearer <token>
```

---

## Error Format

All errors follow this structure:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The email field is required."],
    "password": ["The password must be at least 8 characters."]
  }
}
```

**Common Status Codes:**
| Code | Meaning |
|------|---------|
| 200 | Success |
| 201 | Created |
| 401 | Unauthenticated |
| 403 | Forbidden |
| 404 | Not Found |
| 422 | Validation Error |
| 429 | Rate Limited |
| 500 | Server Error |

---

## Rate Limits

| Endpoint | Limit | Window |
|----------|-------|--------|
| Auth | 10 req/min | Per IP |
| Products | 60 req/min | Per IP |
| Cart/Checkout | 30 req/min | Per user |
| Rewards/Profile | 60 req/min | Per user |

Rate limit headers:
```
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 45
X-RateLimit-Reset: 1700000000
```