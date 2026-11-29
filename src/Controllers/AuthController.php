<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Auth;

class AuthController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function loginForm(array $params): void
    {
        if ($this->auth->isLoggedIn()) {
            header('Location: ' . url('/portal'));
            exit;
        }
        $error = $_SESSION['auth_error'] ?? null;
        unset($_SESSION['auth_error']);
        require ROOT . '/src/Views/auth/login.php';
    }

    public function loginPost(array $params): void
    {
        $result = $this->auth->login(
            $_POST['username'] ?? '',
            $_POST['password'] ?? ''
        );
        if ($result['success']) {
            header('Location: ' . url('/portal'));
        } else {
            $_SESSION['auth_error'] = $result['error'];
            header('Location: ' . url('/auth/login'));
        }
        exit;
    }

    public function registerForm(array $params): void
    {
        if ($this->auth->isLoggedIn()) {
            header('Location: ' . url('/portal'));
            exit;
        }
        $error = $_SESSION['auth_error'] ?? null;
        unset($_SESSION['auth_error']);
        require ROOT . '/src/Views/auth/register.php';
    }

    public function registerPost(array $params): void
    {
        $result = $this->auth->register(
            $_POST['username'] ?? '',
            $_POST['email']    ?? '',
            $_POST['password'] ?? ''
        );
        if ($result['success']) {
            // Direkt einloggen
            $this->auth->login($_POST['username'], $_POST['password']);
            header('Location: ' . url('/portal'));
        } else {
            $_SESSION['auth_error'] = $result['error'];
            header('Location: ' . url('/auth/register'));
        }
        exit;
    }

    public function logout(array $params): void
    {
        $this->auth->logout();
        header('Location: ' . url('/auth/login'));
        exit;
    }
}
