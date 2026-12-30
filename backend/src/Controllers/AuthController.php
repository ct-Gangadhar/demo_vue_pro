<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Captcha;
use App\JwtService;
use App\Request;
use App\Response;
use App\Validator;

final class AuthController
{
    public function __construct(
        private readonly Auth $auth = new Auth(),
        private readonly JwtService $jwt = new JwtService(),
    ) {
    }

    public function captcha(Request $request): never
    {
        Response::success(Captcha::issue(), 'Captcha generated.');
    }

    public function login(Request $request): never
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $captchaId = (string) $request->input('captcha_id', '');
        $captchaCode = (string) $request->input('captcha', '');

        $validator = new Validator();
        $validator->email('email', $email);
        $validator->required('password', $password, 'Password');
        $validator->minLength('password', $password, 8, 'Password');
        $validator->required('captcha', $captchaCode, 'Captcha');
        $validator->regex('captcha', strtoupper($captchaCode), '/^[A-Z0-9]{5}$/', 'Captcha must be the 5-character code shown in the image.');
        if ($captchaId === '') {
            $validator->add('captcha', 'Captcha is required.');
        }
        $validator->throwIfFailed();

        if (!Captcha::verify($captchaId, $captchaCode)) {
            Response::error('Captcha is invalid or expired. Please try again.', 422, ['captcha' => 'Captcha is invalid or expired.']);
        }

        $user = $this->auth->findUserByEmail($email);
        if (!$user || !password_verify($password, $user['password'])) {
            Response::error('Invalid email or password.', 401);
        }

        if ($user['status'] !== 'active') {
            Response::error('This account is inactive.', 403);
        }

        $this->auth->touchLogin((int) $user['id']);
        $accessToken = $this->jwt->issueAccessToken($user);
        $refreshToken = $this->jwt->createRefreshToken();
        $this->auth->persistRefreshToken((int) $user['id'], $refreshToken, $request);
        $this->auth->setRefreshCookie($refreshToken);

        Response::success([
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => \App\Env::int('JWT_ACCESS_TTL', 900),
            'user' => $this->auth->publicUser($user),
        ], 'Signed in successfully.');
    }

    public function refresh(Request $request): never
    {
        $refreshToken = $request->cookie('refresh_token') ?: (string) $request->input('refresh_token', '');
        if ($refreshToken === '') {
            Response::error('Refresh token is missing.', 401);
        }

        $row = $this->auth->findValidRefreshToken($refreshToken);
        if (!$row || $row['status'] !== 'active') {
            $this->auth->clearRefreshCookie();
            Response::error('Refresh token is invalid or expired.', 401);
        }

        $this->auth->revokeRefreshToken($refreshToken);

        $user = [
            'id' => (int) $row['uid'],
            'name' => $row['name'],
            'email' => $row['email'],
            'role' => $row['role'],
            'status' => $row['status'],
            'avatar' => $row['avatar'],
            'last_login_at' => $row['last_login_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];

        $newRefresh = $this->jwt->createRefreshToken();
        $this->auth->persistRefreshToken($user['id'], $newRefresh, $request);
        $this->auth->setRefreshCookie($newRefresh);

        Response::success([
            'access_token' => $this->jwt->issueAccessToken($user),
            'token_type' => 'Bearer',
            'expires_in' => \App\Env::int('JWT_ACCESS_TTL', 900),
            'user' => $this->auth->publicUser($user),
        ], 'Token refreshed.');
    }

    public function logout(Request $request): never
    {
        $refreshToken = $request->cookie('refresh_token') ?: (string) $request->input('refresh_token', '');
        if ($refreshToken !== '') {
            $this->auth->revokeRefreshToken($refreshToken);
        }

        $this->auth->clearRefreshCookie();
        Response::success(null, 'Signed out successfully.');
    }

    public function me(Request $request): never
    {
        $user = $this->auth->requireUser($request);
        Response::success($this->auth->publicUser($user));
    }
}
