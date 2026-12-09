<?php
/**
 * Email Service Helper
 * Handles sending emails via SMTP (PHPMailer) or SendGrid API
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/phpmailer_config.php';

class EmailService {
    private $method; // 'smtp' or 'sendgrid'
    private $smtpConfig;
    private $sendgridApiKey;
    
    public function __construct() {
        // Get email configuration
        $this->method = defined('EMAIL_METHOD') ? EMAIL_METHOD : 'smtp';
        
        if ($this->method === 'smtp') {
            $this->smtpConfig = [
                'host' => defined('SMTP_HOST') ? SMTP_HOST : '',
                'port' => defined('SMTP_PORT') ? SMTP_PORT : 587,
                'username' => defined('SMTP_USERNAME') ? SMTP_USERNAME : '',
                'password' => defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '',
                'from_email' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : '',
                'from_name' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Ecommerce App'
            ];
        } else {
            $this->sendgridApiKey = defined('SENDGRID_API_KEY') ? SENDGRID_API_KEY : '';
        }
    }
    
    /**
     * Send email using configured method
     * @param string $to Recipient email
     * @param string $subject Email subject
     * @param string $body Email body (HTML)
     * @param string $altBody Plain text alternative
     * @param array $attachments Array of file paths
     * @return array Result with success status and message
     */
    public function sendEmail($to, $subject, $body, $altBody = '', $attachments = []) {
        if ($this->method === 'sendgrid') {
            return $this->sendViaSendGrid($to, $subject, $body, $altBody, $attachments);
        } else {
            return $this->sendViaSMTP($to, $subject, $body, $altBody, $attachments);
        }
    }
    
    /**
     * Send email via SMTP using PHPMailer
     */
    private function sendViaSMTP($to, $subject, $body, $altBody, $attachments) {
        $mail = getPHPMailerInstance();

        if (!$mail) {
            return [
                'success' => false,
                'message' => 'PHPMailer not configured or email sending disabled.'
            ];
        }
        
        try {
            // Recipients
            $mail->clearAddresses(); // Clear all previous addresses
            $mail->addAddress($to);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;
            if (!empty($altBody)) {
                $mail->AltBody = $altBody;
            } else {
                $mail->AltBody = strip_tags($body); // Generate plain text from HTML if not provided
            }
            
            // Attachments
            $mail->clearAttachments(); // Clear all previous attachments
            foreach ($attachments as $attachment) {
                if (file_exists($attachment)) {
                    $mail->addAttachment($attachment);
                }
            }
            
            $mail->send();
            
            return [
                'success' => true,
                'message' => 'Email sent successfully'
            ];
            
        } catch (Exception $e) {
            error_log('Email Error: ' . $mail->ErrorInfo);
            return [
                'success' => false,
                'message' => 'Failed to send email: ' . $mail->ErrorInfo
            ];
        }
    }
    
    /**
     * Send email via SendGrid API
     */
    private function sendViaSendGrid($to, $subject, $body, $altBody, $attachments) {
        if (empty($this->sendgridApiKey)) {
            return [
                'success' => false,
                'message' => 'SendGrid API Key not configured'
            ];
        }
        
        $payload = [
            'personalizations' => [
                [
                    'to' => [
                        ['email' => $to]
                    ]
                ]
            ],
            'from' => [
                'email' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'noreply@example.com',
                'name' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Ecommerce App'
            ],
            'subject' => $subject,
            'content' => [
                [
                    'type' => 'text/html',
                    'value' => $body
                ]
            ]
        ];
        
        if (!empty($altBody)) {
            $payload['content'][] = [
                'type' => 'text/plain',
                'value' => $altBody
            ];
        }
        
        // Handle attachments
        if (!empty($attachments)) {
            $payload['attachments'] = [];
            foreach ($attachments as $attachment) {
                if (file_exists($attachment)) {
                    $payload['attachments'][] = [
                        'content' => base64_encode(file_get_contents($attachment)),
                        'filename' => basename($attachment),
                        'type' => mime_content_type($attachment),
                        'disposition' => 'attachment'
                    ];
                }
            }
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.sendgrid.com/v3/mail/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->sendgridApiKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            error_log('SendGrid Error: ' . $error);
            return [
                'success' => false,
                'message' => 'Failed to send email: ' . $error
            ];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success' => true,
                'message' => 'Email sent successfully'
            ];
        } else {
            $errorData = json_decode($response, true);
            $errorMsg = isset($errorData['errors'][0]['message']) 
                ? $errorData['errors'][0]['message'] 
                : 'Unknown error';
            
            error_log('SendGrid Response Error: ' . $response);
            return [
                'success' => false,
                'message' => 'Failed to send email: ' . $errorMsg
            ];
        }
    }
    
    /**
     * Send order confirmation email
     */
    public function sendOrderConfirmation($userEmail, $userName, $orderData) {
        $subject = "Order Confirmation - Order #" . $orderData['order_number'];
        
        $body = $this->getOrderConfirmationTemplate($userName, $orderData);
        $altBody = $this->getOrderConfirmationPlainText($userName, $orderData);
        
        return $this->sendEmail($userEmail, $subject, $body, $altBody);
    }
    
    /**
     * Send order status update email
     */
    public function sendOrderStatusUpdate($userEmail, $userName, $orderData, $status) {
        $subject = "Order Status Update - Order #" . $orderData['order_number'];
        
        $body = $this->getOrderStatusUpdateTemplate($userName, $orderData, $status);
        $altBody = $this->getOrderStatusUpdatePlainText($userName, $orderData, $status);
        
        return $this->sendEmail($userEmail, $subject, $body, $altBody);
    }
    
    /**
     * Get order confirmation email template
     */
    private function getOrderConfirmationTemplate($userName, $orderData) {
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'], 2);
        $date = date('F d, Y', strtotime($orderData['created_at']));
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #4CAF50; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f9f9f9; }
                .order-details { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; }
                .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>Order Confirmed!</h1>
                </div>
                <div class='content'>
                    <p>Dear $userName,</p>
                    <p>Thank you for your order! We've received your order and will process it shortly.</p>
                    <div class='order-details'>
                        <h3>Order Details</h3>
                        <p><strong>Order Number:</strong> $orderNumber</p>
                        <p><strong>Order Date:</strong> $date</p>
                        <p><strong>Total Amount:</strong> \$$total</p>
                    </div>
                    <p>You can track your order status in your account.</p>
                    <p>Thank you for shopping with us!</p>
                </div>
                <div class='footer'>
                    <p>This is an automated email. Please do not reply.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Get order confirmation plain text
     */
    private function getOrderConfirmationPlainText($userName, $orderData) {
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'], 2);
        $date = date('F d, Y', strtotime($orderData['created_at']));
        
        return "Dear $userName,\n\nThank you for your order! We've received your order and will process it shortly.\n\nOrder Details:\nOrder Number: $orderNumber\nOrder Date: $date\nTotal Amount: \$$total\n\nYou can track your order status in your account.\n\nThank you for shopping with us!";
    }
    
    /**
     * Get order status update email template
     */
    private function getOrderStatusUpdateTemplate($userName, $orderData, $status) {
        $orderNumber = $orderData['order_number'];
        $statusText = ucfirst($status);
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #2196F3; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f9f9f9; }
                .status { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; text-align: center; }
                .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>Order Status Update</h1>
                </div>
                <div class='content'>
                    <p>Dear $userName,</p>
                    <p>Your order status has been updated.</p>
                    <div class='status'>
                        <h3>Order #$orderNumber</h3>
                        <p><strong>New Status:</strong> $statusText</p>
                    </div>
                    <p>You can track your order in your account.</p>
                </div>
                <div class='footer'>
                    <p>This is an automated email. Please do not reply.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Get order status update plain text
     */
    private function getOrderStatusUpdatePlainText($userName, $orderData, $status) {
        $orderNumber = $orderData['order_number'];
        $statusText = ucfirst($status);
        
        return "Dear $userName,\n\nYour order status has been updated.\n\nOrder #$orderNumber\nNew Status: $statusText\n\nYou can track your order in your account.";
    }
    
    /**
     * Send invoice email to customer
     * @param string $userEmail Customer email
     * @param string $userName Customer name
     * @param array $orderData Order information
     * @param string $invoiceUrl Invoice URL with token
     * @return array Result with success status and message
     */
    public function sendInvoiceEmail($userEmail, $userName, $orderData, $invoiceUrl) {
        $subject = "Invoice for Order #" . $orderData['order_number'];
        
        $body = $this->getInvoiceEmailTemplate($userName, $orderData, $invoiceUrl);
        $altBody = $this->getInvoiceEmailPlainText($userName, $orderData, $invoiceUrl);
        
        return $this->sendEmail($userEmail, $subject, $body, $altBody);
    }
    
    /**
     * Get invoice email template
     */
    private function getInvoiceEmailTemplate($userName, $orderData, $invoiceUrl) {
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'] ?? 0, 2);
        $date = date('F d, Y', strtotime($orderData['created_at'] ?? 'now'));
        $storeName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'E-Commerce Store';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #6495ED 0%, #4a7bc8 100%); color: white; padding: 30px 20px; text-align: center; border-radius: 8px 8px 0 0; }
                .header h1 { margin: 0; font-size: 28px; }
                .content { padding: 30px 20px; background: #f9f9f9; }
                .invoice-box { background: white; padding: 25px; margin: 20px 0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
                .invoice-box h2 { margin-top: 0; color: #6495ED; }
                .invoice-details { margin: 15px 0; }
                .invoice-details p { margin: 8px 0; }
                .invoice-details strong { color: #333; }
                .button-container { text-align: center; margin: 30px 0; }
                .btn { display: inline-block; padding: 15px 30px; background: #6495ED; color: white; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px; transition: background 0.3s; }
                .btn:hover { background: #4a7bc8; }
                .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; background: #f0f0f0; border-radius: 0 0 8px 8px; }
                .info-box { background: #e8f4f8; border-left: 4px solid #6495ED; padding: 15px; margin: 20px 0; border-radius: 4px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>📄 Your Invoice</h1>
                </div>
                <div class='content'>
                    <p>Dear <strong>$userName</strong>,</p>
                    <p>Thank you for your order! Your invoice is ready for download.</p>
                    
                    <div class='invoice-box'>
                        <h2>Invoice Details</h2>
                        <div class='invoice-details'>
                            <p><strong>Order Number:</strong> $orderNumber</p>
                            <p><strong>Order Date:</strong> $date</p>
                            <p><strong>Total Amount:</strong> \$$total</p>
                        </div>
                    </div>
                    
                    <div class='button-container'>
                        <a href='$invoiceUrl' class='btn' style='color: white; text-decoration: none;'>View & Download Invoice</a>
                    </div>
                    
                    <div class='info-box'>
                        <p style='margin: 0;'><strong>📌 Important:</strong> You can view, print, or download your invoice as PDF using the button above. The invoice link is valid and secure.</p>
                    </div>
                    
                    <p>If you have any questions about your order, please contact our support team.</p>
                    <p>Thank you for shopping with <strong>$storeName</strong>!</p>
                </div>
                <div class='footer'>
                    <p>This is an automated email. Please do not reply to this email.</p>
                    <p>&copy; " . date('Y') . " $storeName. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Get invoice email plain text
     */
    private function getInvoiceEmailPlainText($userName, $orderData, $invoiceUrl) {
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'] ?? 0, 2);
        $date = date('F d, Y', strtotime($orderData['created_at'] ?? 'now'));
        $storeName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'E-Commerce Store';
        
        return "Dear $userName,\n\nThank you for your order! Your invoice is ready for download.\n\nInvoice Details:\nOrder Number: $orderNumber\nOrder Date: $date\nTotal Amount: \$$total\n\nView and Download Invoice:\n$invoiceUrl\n\nYou can view, print, or download your invoice as PDF using the link above.\n\nIf you have any questions about your order, please contact our support team.\n\nThank you for shopping with $storeName!\n\n---\nThis is an automated email. Please do not reply to this email.";
    }
}

