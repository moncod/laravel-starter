<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\SocialLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\ForgotPasswordRateLimiter;
use App\Services\Auth\SocialAuthenticationService;
use App\Services\Notifications\SecurityNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const PASSWORD_RESET_RESPONSE = 'If an account exists for that email, a password reset link has been sent.';

    public function __construct(
        private readonly AuthenticationService $authenticationService,
        private readonly SocialAuthenticationService $socialAuthenticationService,
        private readonly ForgotPasswordRateLimiter $forgotPasswordRateLimiter,
        private readonly SecurityNotificationService $securityNotificationService,
    ) {}

    /**
     * Authenticate a user and issue a Sanctum bearer token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authenticationService->authenticate(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        return $this->authenticatedResponse($user);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $retryAfter = $this->forgotPasswordRateLimiter->hit(
            $request->string('email')->toString(),
            $request->ip(),
        );

        if ($retryAfter !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Too many password reset requests. Please try again later.',
                'errors' => (object) [],
            ], 429, ['Retry-After' => (string) $retryAfter]);
        }

        try {
            $this->authenticationService->sendPasswordResetLink(
                $request->string('email')->toString(),
            );
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to process the password reset request.',
                'errors' => (object) [],
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => self::PASSWORD_RESET_RESPONSE,
            'data' => null,
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $wasReset = $this->authenticationService->resetPassword(
            $request->safe()->only(['email', 'password', 'password_confirmation', 'token']),
        );

        if (! $wasReset) {
            return response()->json([
                'success' => false,
                'message' => 'This password reset link is invalid or has expired.',
                'errors' => (object) [],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully.',
            'data' => null,
        ]);
    }

    public function google(SocialLoginRequest $request): JsonResponse
    {
        return $this->socialLogin('google', $request);
    }

    public function apple(SocialLoginRequest $request): JsonResponse
    {
        return $this->socialLogin('apple', $request);
    }

    private function socialLogin(string $provider, SocialLoginRequest $request): JsonResponse
    {
        try {
            $user = $this->socialAuthenticationService->authenticate(
                $provider,
                $request->string('id_token')->toString(),
                $request->string('nonce')->toString() ?: null,
                $request->string('name')->toString() ?: null,
            );
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['id_token' => [$exception->getMessage()]]);
        }

        return $this->authenticatedResponse($user, ucfirst($provider).' login successful.');
    }

    private function authenticatedResponse(User $user, string $message = 'Login successful.'): JsonResponse
    {
        $token = $user->createToken('flutter-app')->plainTextToken;
        $this->securityNotificationService->newLogin($user);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'user' => (new UserResource($user))->resolve(),
                'token' => $token,
            ],
        ]);
    }

    /**
     * Revoke the token used for this request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout successful.',
            'data' => null,
        ]);
    }

    /**
     * Return the authenticated user's safe API representation.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'User retrieved successfully.',
            'data' => (new UserResource($request->user()))->resolve(),
        ]);
    }
}
