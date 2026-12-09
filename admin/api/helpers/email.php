<?php
/**
 * Email Helper Functions
 * Handles email sending functionality
 * Uses PHPMailer if available, falls back to mail() function
 */

// Load PHPMailer configuration
require_once __DIR__ . '/phpmailer_config.php';

/**
 * Send password reset email
 */
function sendPasswordResetEmail($email, $name, $resetToken) {
    $resetLink = BASE_URL . 'reset-password.php?token=' . $resetToken;
    
    // For mobile app, we'll send the token directly
    // In production, you might want to use a deep link: yourapp://reset-password?token={$resetToken}
    $mobileResetLink = 'yourapp://reset-password?token=' . $resetToken;
    
    $subject = 'Password Reset Request - FOS Productions';
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
            .button { display: inline-block; padding: 12px 30px; background: #FF6B9D; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
            .token-box { background: #fff; padding: 15px; border: 2px dashed #ddd; border-radius: 5px; margin: 20px 0; text-align: center; font-family: monospace; word-break: break-all; }
            .footer { text-align: center; margin-top: 30px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>Grace & Good</h1>
                <p>Password Reset Request</p>
            </div>
            <div class='content'>
                <p>Hello {$name},</p>
                <p>We received a request to reset your password. Click the button below to reset your password:</p>
                <p style='text-align: center;'>
                    <a href='{$resetLink}' class='button'>Reset Password</a>
                </p>
                <p>Or enter this 6-digit OTP in the app:</p>
                <div class='token-box'>
                    <strong>{$resetToken}</strong>
                </div>
                <p><strong>This OTP expires in 1 hour.</strong></p>
                <p>If you didn't request this password reset, please ignore this email.</p>
                <p>Best regards,<br>Grace & Good Team</p>
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " Grace & Good. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    // Use centralized email sending function
    return sendEmail($email, $subject, $message);
}

/**
 * Send welcome email after registration
 */
function sendWelcomeEmail($email, $name) {
    $subject = 'Welcome to Grace & Good!';
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
            .button { display: inline-block; padding: 12px 30px; background: #FF6B9D; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
            .footer { text-align: center; margin-top: 30px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>Grace & Good</h1>
                <p>Welcome to Our Family!</p>
            </div>
            <div class='content'>
                <p>Hello {$name},</p>
                <p>Thank you for joining Grace & Good! We're excited to have you as part of our community.</p>
                <p>You can now:</p>
                <ul>
                    <li>Browse our amazing collection of products</li>
                    <li>Enjoy exclusive member benefits</li>
                    <li>Get special offers and discounts</li>
                    <li>Track your orders easily</li>
                </ul>
                <p style='text-align: center;'>
                    <a href='" . BASE_URL . "' class='button'>Start Shopping</a>
                </p>
                <p>If you have any questions, feel free to reach out to our support team.</p>
                <p>Best regards,<br>Grace & Good Team</p>
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " Grace & Good. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    // Use centralized email sending function
    return sendEmail($email, $subject, $message);
}

/**
 * Send invoice email (same pattern as password reset)
 */
function sendInvoiceEmailDirect($email, $name, $orderData, $invoiceUrl) {
    $orderNumber = $orderData['order_number'] ?? 'N/A';
    $total = number_format($orderData['total_amount'] ?? 0, 2);
    $date = date('F d, Y', strtotime($orderData['created_at'] ?? 'now'));
    
    $subject = 'Invoice for Order #' . $orderNumber . ' - Grace & Good';
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #6495ED 0%, #4a7bc8 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
            .button { display: inline-block; padding: 15px 30px; background: #6495ED; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; font-weight: bold; }
            .invoice-box { background: #fff; padding: 20px; border: 2px solid #ddd; border-radius: 5px; margin: 20px 0; }
            .invoice-box h3 { margin-top: 0; color: #6495ED; }
            .info-box { background: #e8f4f8; border-left: 4px solid #6495ED; padding: 15px; margin: 20px 0; border-radius: 4px; }
            .footer { text-align: center; margin-top: 30px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>📄 Your Invoice</h1>
                <p>Order #{$orderNumber}</p>
            </div>
            <div class='content'>
                <p>Hello {$name},</p>
                <p>Thank you for your order! Your invoice is ready for download.</p>
                
                <div class='invoice-box'>
                    <h3>Invoice Details</h3>
                    <p><strong>Order Number:</strong> {$orderNumber}</p>
                    <p><strong>Order Date:</strong> {$date}</p>
                    <p><strong>Total Amount:</strong> \${$total}</p>
                </div>
                
                <p style='text-align: center;'>
                    <a href='{$invoiceUrl}' class='button'>View & Download Invoice</a>
                </p>
                
                <div class='info-box'>
                    <p style='margin: 0;'><strong>📌 Important:</strong> You can view, print, or download your invoice as PDF using the button above. The invoice link is valid and secure.</p>
                </div>
                
                <p>If you have any questions about your order, please contact our support team.</p>
                <p>Thank you for shopping with <strong>Grace & Good</strong>!</p>
                <p>Best regards,<br>Grace & Good Team</p>
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " Grace & Good. All rights reserved.</p>
                <p>This is an automated email. Please do not reply.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    // Use centralized email sending function (same as password reset)
    return sendEmail($email, $subject, $message);
}

/**
 * Check if email sending is configured
 */
function isEmailConfigured() {
    // Check if email is enabled in config
    if (!getEmailConfig('enabled', true)) {
        return false;
    }
    
    // Check if PHPMailer is available or mail() function is available
    return isPHPMailerAvailable() || function_exists('mail');
}

?>

