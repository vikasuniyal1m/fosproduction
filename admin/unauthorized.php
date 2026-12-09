<?php
// unauthorized.php
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied - Clifton Daye</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .error-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            padding: 3rem;
            text-align: center;
            max-width: 500px;
            width: 100%;
        }
        .error-icon {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 1rem;
        }
        .error-title {
            color: #dc3545;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 30px;
            border-radius: 25px;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="error-icon">
            <iconify-icon icon="mdi:shield-account" width="64" height="64"></iconify-icon>
        </div>
        <h1 class="error-title">Access Denied</h1>
        <p class="text-muted mb-4">You do not have sufficient permissions to access this page.</p>
        
        <div class="alert alert-warning mb-4">
            <strong>Required Role:</strong> Administrator or Super Administrator
        </div>
        
        <p class="text-muted small mb-4">
            If you believe this is an error, please contact your system administrator.
        </p>
        
        <div class="d-grid gap-2">
            <a href="index.php" class="btn btn-primary">
                <iconify-icon icon="mdi:home" class="me-2"></iconify-icon>
                Return to Dashboard
            </a>
            <a href="logout.php" class="btn btn-outline-secondary">
                <iconify-icon icon="mdi:logout" class="me-2"></iconify-icon>
                Login with Different Account
            </a>
        </div>
    </div>

    <!-- Iconify -->
    <script src="https://code.iconify.design/iconify-icon/1.0.7/iconify-icon.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>