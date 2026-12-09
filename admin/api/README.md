# 📱 E-Commerce Mobile App API Documentation

## 🚀 Base URL
```
http://your-domain.com/ecommercepanel/api/
```

## 🔐 Authentication

Most APIs require authentication token. Include token in request header:
```
Authorization: Bearer {your_token}
```

Or as query parameter:
```
?token={your_token}
```

---

## 📋 API Endpoints

### 🔑 Authentication APIs

#### 1. Register User
- **URL:** `POST /api/auth/register.php`
- **Auth:** Not required
- **Body:**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "phone": "1234567890",
  "password": "password123",
  "confirm_password": "password123"
}
```
- **Response:**
```json
{
  "success": true,
  "message": "Registration successful",
  "data": {
    "user": {...},
    "token": "api_token_here"
  }
}
```

#### 2. Login
- **URL:** `POST /api/auth/login.php`
- **Auth:** Not required
- **Body:**
```json
{
  "email": "john@example.com",
  "password": "password123"
}
```
OR
```json
{
  "phone": "1234567890",
  "password": "password123"
}
```

#### 3. Forgot Password
- **URL:** `POST /api/auth/forgot-password.php`
- **Body:**
```json
{
  "email": "john@example.com"
}
```

#### 4. Reset Password
- **URL:** `POST /api/auth/reset-password.php`
- **Body:**
```json
{
  "token": "reset_token",
  "password": "newpassword123",
  "confirm_password": "newpassword123"
}
```

---

### 👤 User APIs

#### 5. Get/Update Profile
- **URL:** `GET /api/user/profile.php` (Get)
- **URL:** `PUT /api/user/profile.php` (Update)
- **Auth:** Required
- **Update Body:**
```json
{
  "name": "John Doe",
  "phone": "1234567890"
}
```

---

### 📦 Category APIs

#### 6. Get Categories List
- **URL:** `GET /api/categories/list.php`
- **Query Params:**
  - `parent_id` (optional) - Get subcategories
  - `status` (optional) - active/inactive (default: active)
  - `include_products` (optional) - true/false

#### 7. Get Category Details
- **URL:** `GET /api/categories/details.php?id={category_id}`

---

### 🛍️ Product APIs

#### 8. Get Products List
- **URL:** `GET /api/products/list.php`
- **Query Params:**
  - `page` (default: 1)
  - `limit` (default: 20, max: 100)
  - `category_id` (optional)
  - `status` (default: active)
  - `sort` - newest, price_low, price_high, popular
  - `search` (optional)
  - `min_price`, `max_price` (optional)
  - `featured` (optional) - true/false

#### 9. Get Product Details
- **URL:** `GET /api/products/details.php?id={product_id}`
- **URL:** `GET /api/products/details.php?slug={product_slug}`

#### 10. Search Products
- **URL:** `GET /api/products/search.php`
- **Query Params:**
  - `q` - Search query
  - `category_id` (optional)
  - `min_price`, `max_price` (optional)
  - `rating` (optional) - 1-5
  - `in_stock` (optional) - true/false
  - `sort` - relevance, price_low, price_high, newest, popular

#### 11. Get Featured Products
- **URL:** `GET /api/products/featured.php`
- **Query Params:**
  - `limit` (default: 10)

#### 12. Get Bestseller Products
- **URL:** `GET /api/products/bestsellers.php`
- **Query Params:**
  - `limit` (default: 10)
  - `category_id` (optional)

#### 13. Get New Arrivals
- **URL:** `GET /api/products/new-arrivals.php`
- **Query Params:**
  - `limit` (default: 10)
  - `days` (default: 30) - Products added in last N days

---

### 🎟️ Coupon APIs

#### 14. Validate Coupon
- **URL:** `POST /api/coupons/validate.php`
- **Auth:** Required
- **Body:**
```json
{
  "code": "SAVE20",
  "total_amount": 100.00
}
```

#### 15. Get Available Coupons
- **URL:** `GET /api/coupons/available.php`

---

### ⚡ Flash Sales APIs

#### 16. Get Flash Sales
- **URL:** `GET /api/flash-sales/list.php`
- **Query Params:**
  - `status` - active, upcoming, all (default: active)

---

### ⭐ Review APIs

#### 17. Get Product Reviews
- **URL:** `GET /api/reviews/list.php?product_id={id}`
- **Query Params:**
  - `page`, `limit`
  - `rating` (optional) - Filter by rating 1-5

#### 18. Create Review
- **URL:** `POST /api/reviews/create.php`
- **Auth:** Required
- **Body:**
```json
{
  "product_id": 1,
  "rating": 5,
  "title": "Great product!",
  "comment": "Very satisfied with the quality"
}
```

---

### 🔔 Notification APIs

#### 19. Get Notifications
- **URL:** `GET /api/notifications/list.php`
- **Auth:** Required
- **Query Params:**
  - `page`, `limit`
  - `unread_only` (optional) - true/false

---

## 📝 Response Format

All APIs return JSON in this format:

### Success Response
```json
{
  "success": true,
  "message": "Operation successful",
  "timestamp": "2024-01-01 12:00:00",
  "data": {
    // Response data here
  }
}
```

### Error Response
```json
{
  "success": false,
  "message": "Error message",
  "timestamp": "2024-01-01 12:00:00",
  "data": {
    "errors": {
      "field": "Error message"
    }
  }
}
```

---

## 🔒 Status Codes

- `200` - OK` - Success
- `201` - Created` - Resource created
- `400` - Bad Request` - Invalid input
- `401` - Unauthorized` - Authentication required
- `404` - Not Found` - Resource not found
- `405` - Method Not Allowed` - Wrong HTTP method
- `422` - Validation Error` - Validation failed
- `500` - Server Error` - Internal server error

---

## 📌 Notes

1. All dates are in `Y-m-d H:i:s` format (Asia/Kolkata timezone)
2. All prices are in decimal format (float)
3. Image URLs are absolute URLs
4. Pagination default: page=1, limit=20, max_limit=100
5. Token expires after 30 days (can be regenerated on login)

---

## 🚧 Coming Soon

- Cart APIs
- Wishlist APIs
- Order APIs
- Payment APIs
- Address Management APIs
- Loyalty Program APIs
- Referral APIs

---

**Last Updated:** 2024-01-01

