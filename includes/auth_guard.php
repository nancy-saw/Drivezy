<?php
/**
 * DRIVEZY - Authentication, Authorization & CSRF Guard
 */

require_once __DIR__ . '/../config/config.php';

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return !empty($_SESSION['csrf_token']) && is_string($submitted) && hash_equals($_SESSION['csrf_token'], $submitted);
}

function requireCsrfOrAbort(): void
{
    if (!verifyCsrf()) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_starts_with($_SERVER['REQUEST_URI'] ?? '', BASE_URL . '/api/')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid or expired security token (CSRF). Please refresh the page.']);
            exit;
        }
        $_SESSION['flash_toast'] = ['type' => 'error', 'message' => 'Security token expired. Please try again.'];
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/index.php')));
        exit;
    }
}

function isCustomerLoggedIn(): bool
{
    return !empty($_SESSION['customer']['id']);
}

function currentCustomer(): ?array
{
    return $_SESSION['customer'] ?? null;
}

function currentCustomerId(): ?int
{
    return isset($_SESSION['customer']['id']) ? (int)$_SESSION['customer']['id'] : null;
}

function requireCustomerAuth(): void
{
    if (!isCustomerLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? (BASE_URL . '/customer/dashboard.php');
        $_SESSION['flash_toast'] = ['type' => 'warning', 'message' => 'Please sign in to continue.'];
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin']['id']);
}

function currentAdmin(): ?array
{
    return $_SESSION['admin'] ?? null;
}

function currentAdminId(): ?int
{
    return isset($_SESSION['admin']['id']) ? (int)$_SESSION['admin']['id'] : null;
}

function requireAdminAuth(array $allowedRoles = []): void
{
    if (!isAdminLoggedIn()) {
        $_SESSION['flash_toast'] = ['type' => 'warning', 'message' => 'Admin authentication required.'];
        header('Location: ' . BASE_URL . '/admin/index.php');
        exit;
    }
    if (!empty($allowedRoles) && !in_array($_SESSION['admin']['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        die('Access Denied: Insufficient administrative privileges.');
    }
}
