-- Run on production MySQL for 10k+ scale
ALTER TABLE products ADD INDEX idx_products_status_featured (status, featured);
ALTER TABLE products ADD INDEX idx_products_status_category (status, category_id);
ALTER TABLE products ADD INDEX idx_products_status_digital (status, is_digital);
ALTER TABLE products ADD INDEX idx_products_created (created_at);
ALTER TABLE products ADD INDEX idx_products_sale (sale_price, price);
ALTER TABLE product_images ADD INDEX idx_pi_product_primary (product_id, is_primary);
ALTER TABLE reviews ADD INDEX idx_reviews_product_status (product_id, status);
ALTER TABLE cart ADD INDEX idx_cart_user (user_id);
ALTER TABLE orders ADD INDEX idx_orders_user_payment (user_id, payment_status);
ALTER TABLE order_items ADD INDEX idx_oi_product (product_id);
ALTER TABLE users ADD INDEX idx_users_api_token (api_token);
ALTER TABLE notifications ADD INDEX idx_notifications_status_created (status, created_at);
