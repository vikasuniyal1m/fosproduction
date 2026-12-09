<?php
/**
 * PHPMailer Master Configuration File
 * Centralized email configuration for all email sending functionality
 * 
 * Usage:
 * require_once __DIR__ . '/phpmailer_config.php';
 * $mailer = getPHPMailerInstance();
 * 
 * Then use $mailer to send emails
 */

// Check if PHPMailer is available
// If using Composer: require_once __DIR__ . '/../../vendor/autoload.php';
// If using manual installation: require_once __DIR__ . '/../../PHPMailer/PHPMailer.php';

// Try to load PHPMailer (adjust path based on your installation)
$phpmailerLoaded = false;

// Method 1: Try Composer autoload
if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $phpmailerLoaded = true;
}

// Method 2: Try manual PHPMailer installation
if (!$phpmailerLoaded && file_exists(__DIR__ . '/../../PHPMailer/src/PHPMailer.php')) {
    require_once __DIR__ . '/../../PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../../PHPMailer/src/SMTP.php';
    require_once __DIR__ . '/../../PHPMailer/src/Exception.php';
    $phpmailerLoaded = true;
}

// Method 3: Try alternative path
if (!$phpmailerLoaded && file_exists(__DIR__ . '/../../includes/PHPMailer/PHPMailer.php')) {
    require_once __DIR__ . '/../../includes/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../../includes/PHPMailer/SMTP.php';
    require_once __DIR__ . '/../../includes/PHPMailer/Exception.php';
    $phpmailerLoaded = true;
}

/**
 * Get PHPMailer instance with configured settings
 * 
 * @return PHPMailer|false Returns PHPMailer instance or false if not available
 */
function getPHPMailerInstance() {
    global $phpmailerLoaded;
    
    if (!$phpmailerLoaded || !class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        return false;
    }
    
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    
    try {
        // Check if email is enabled
        if (!getEmailConfig('enabled', true)) {
            return false;
        }
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = getEmailConfig('smtp_host', 'smtp.gmail.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = getEmailConfig('smtp_username', '');
        $mail->Password   = getEmailConfig('smtp_password', '');
        
        // Handle encryption type (ssl/tls from config file)
        $encryption = getEmailConfig('smtp_encryption', 'tls');
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            // If it's already a PHPMailer constant value, use it directly
            $mail->SMTPSecure = $encryption;
        }
        
        $mail->Port       = (int)getEmailConfig('smtp_port', 587);
        $mail->CharSet    = 'UTF-8';
        
        // Enable verbose debug output
        if (getEmailConfig('debug', false) || (defined('EMAIL_DEBUG') && EMAIL_DEBUG)) {
            $mail->SMTPDebug = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
        } else {
            $mail->SMTPDebug = \PHPMailer\PHPMailer\SMTP::DEBUG_OFF;
        }
        
        // From address
        $mail->setFrom(
            getEmailConfig('from_email', 'noreply@' . parse_url(BASE_URL, PHP_URL_HOST)),
            getEmailConfig('from_name', 'Grace & Good')
        );
        
        // Reply-To address
        $mail->addReplyTo(
            getEmailConfig('reply_to_email', 'support@' . parse_url(BASE_URL, PHP_URL_HOST)),
            getEmailConfig('reply_to_name', 'Grace & Good Support')
        );
        
        return $mail;
        
    } catch (\Exception $e) {
        error_log("PHPMailer configuration error: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Get email configuration value
 * Reads from config file: api/config/email_config.php
 * 
 * @param string $key Configuration key
 * @param mixed $default Default value if not found
 * @return mixed Configuration value
 */
function getEmailConfig($key, $default = '') {
    // Load email config from file
    static $emailConfig = null;
    
    if ($emailConfig === null) {
        $configFile = __DIR__ . '/../config/email_config.php';
        if (file_exists($configFile)) {
            $emailConfig = require $configFile;
        } else {
            $emailConfig = [];
        }
    }
    
    // Return config value if exists, otherwise return default
    return $emailConfig[$key] ?? $default;
}

/**
 * Check if PHPMailer is available
 * 
 * @return bool True if PHPMailer is loaded, false otherwise
 */
function isPHPMailerAvailable() {
    global $phpmailerLoaded;
    return $phpmailerLoaded && class_exists('PHPMailer\PHPMailer\PHPMailer');
}

/**
 * Send email using PHPMailer (if available) or fallback to mail()
 * 
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $body Email body (HTML)
 * @param string $altBody Plain text alternative (optional)
 * @return bool True if sent successfully, false otherwise
 */
function sendEmail($to, $subject, $body, $altBody = '') {
    // Check if email is enabled
    if (!getEmailConfig('enabled', true)) {
        error_log("Email sending is disabled in config");
        return false;
    }
    
    // Try PHPMailer first
    if (isPHPMailerAvailable()) {
        $mail = getPHPMailerInstance();
        if ($mail) {
            try {
                $mail->addAddress($to);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = $body;
                if (!empty($altBody)) {
                    $mail->AltBody = $altBody;
                } else {
                    // Create plain text version from HTML
                    $mail->AltBody = strip_tags($body);
                }
                
                $result = $mail->send();
                if ($result) {
                    error_log("Email sent successfully via PHPMailer to: {$to}");
                    return true;
                } else {
                    error_log("PHPMailer send() returned false. Error: {$mail->ErrorInfo}");
                }
            } catch (\Exception $e) {
                error_log("PHPMailer Exception: {$e->getMessage()}");
                error_log("PHPMailer ErrorInfo: {$mail->ErrorInfo}");
                // Fallback to mail() if PHPMailer fails
            }
        } else {
            error_log("getPHPMailerInstance() returned false");
        }
    } else {
        error_log("PHPMailer is not available, using mail() fallback");
    }
    
    // Fallback to PHP mail() function
    $fromEmail = getEmailConfig('from_email', 'noreply@' . parse_url(BASE_URL, PHP_URL_HOST));
    $fromName = getEmailConfig('from_name', 'Grace & Good');
    $replyTo = getEmailConfig('reply_to_email', 'support@' . parse_url(BASE_URL, PHP_URL_HOST));
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: {$fromName} <{$fromEmail}>" . "\r\n";
    $headers .= "Reply-To: {$replyTo}" . "\r\n";
    
    $result = @mail($to, $subject, $body, $headers);
    if ($result) {
        error_log("Email sent successfully via mail() function to: {$to}");
        return true;
    } else {
        error_log("mail() function returned false for: {$to}");
        $lastError = error_get_last();
        if ($lastError && $lastError['type'] === E_WARNING) {
            error_log("PHP mail() error: " . $lastError['message']);
        }
        return false;
    }
}

?>

