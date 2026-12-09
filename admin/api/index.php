<?php
/**
 * API Index - Redirect to test tool or show API info
 */
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Commerce API</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 12px;
            padding: 40px;
            max-width: 600px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            text-align: center;
        }
        h1 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 2.5em;
        }
        p {
            color: #666;
            margin-bottom: 30px;
            font-size: 1.1em;
        }
        .btn {
            display: inline-block;
            padding: 15px 30px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            margin: 10px;
            transition: all 0.3s;
        }
        .btn:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .links {
            margin-top: 30px;
            padding-top: 30px;
            border-top: 2px solid #eee;
        }
        .links a {
            display: block;
            color: #667eea;
            text-decoration: none;
            margin: 10px 0;
            padding: 10px;
            border-radius: 6px;
            transition: background 0.3s;
        }
        .links a:hover {
            background: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🚀 E-Commerce API</h1>
        <p>Welcome to the E-Commerce Mobile App API</p>
        
        <a href="test-all-apis.php" class="btn">🧪 Test All APIs</a>
        <a href="README.md" class="btn" style="background: #28a745;">📚 API Documentation</a>
        
        <div class="links">
            <h3 style="color: #333; margin-bottom: 15px;">Quick Links:</h3>
            <a href="auth/login.php">🔐 Authentication APIs</a>
            <a href="products/list.php">🛍️ Products APIs</a>
            <a href="categories/list.php">📦 Categories APIs</a>
            <a href="coupons/available.php">🎟️ Coupons APIs</a>
        </div>
        
        <div style="margin-top: 30px; padding-top: 20px; border-top: 2px solid #eee; color: #999; font-size: 0.9em;">
            <p>Base URL: <strong>https://admin.fosproductions.org/api/</strong></p>
        </div>
    </div>
</body>
</html>

