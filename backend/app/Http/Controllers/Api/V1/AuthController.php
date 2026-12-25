<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DevicePlatform;
use App\Enums\UserRole;
use App\Exceptions\DeviceLimitException;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\DeviceSessionService;
use App\Services\SubscriptionService;
use App\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(
        private readonly DeviceSessionService $deviceSessionService,
        private readonly SubscriptionService $subscriptionService,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $normalizedPhone = PhoneNormalizer::normalize((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:8', 'max:25', 'regex:/^\+?[0-9]{8,20}$/', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:6', 'max:100', 'confirmed'],
            'device_id' => ['required', 'string', 'min:4', 'max:128'],
            'device_name' => ['required', 'string', 'max:120'],
            'platform' => ['required', Rule::enum(DevicePlatform::class)],
            'app_version' => ['nullable', 'string', 'max:30'],
        ]);

        $user = User::create([
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => UserRole::Client,
            'is_active' => true,
        ]);

        $subscription = $this->subscriptionService->startTrialIfEligible($user);

        $session = $this->deviceSessionService->createSession(
            user: $user,
            deviceId: $validated['device_id'],
            deviceName: $validated['device_name'],
            platform: DevicePlatform::from($validated['platform']),
            appVersion: $validated['app_version'] ?? null,
            ipAddress: $request->ip(),
        );

        return response()->json([
            'token' => $session['token'],
            'user' => $this->formatUser($user),
            'subscription' => $this->formatSubscription($subscription),
            'device' => $this->formatDevice($session['device']),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $normalizedPhone = PhoneNormalizer::normalize((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:25'],
            'password' => ['required', 'string', 'max:100'],
            'device_id' => ['required', 'string', 'min:4', 'max:128'],
            'device_name' => ['required', 'string', 'max:120'],
            'platform' => ['required', Rule::enum(DevicePlatform::class)],
            'app_version' => ['nullable', 'string', 'max:30'],
            'replace_device_id' => ['nullable', 'integer'],
        ]);

        $user = User::where('phone', $validated['phone'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Numéro de téléphone ou mot de passe incorrect.',
            ], 422);
        }

        if (! $user->is_active) {
            return response()->json([
                'code' => 'ACCOUNT_DISABLED',
                'message' => 'Votre compte est désactivé. Contactez le support.',
            ], 403);
        }

        try {
            $session = $this->deviceSessionService->createSession(
                user: $user,
                deviceId: $validated['device_id'],
                deviceName: $validated['device_name'],
                platform: DevicePlatform::from($validated['platform']),
                appVersion: $validated['app_version'] ?? null,
                ipAddress: $request->ip(),
                replaceDeviceId: isset($validated['replace_device_id']) ? (int) $validated['replace_device_id'] : null,
            );
        } catch (DeviceLimitException $e) {
            return response()->json([
                'code' => 'DEVICE_LIMIT_REACHED',
                'message' => $e->getMessage(),
                'max_devices' => $e->maxDevices,
                'active_devices' => $e->activeDevices->map(fn (UserDevice $d) => $this->formatDevice($d))->values(),
            ], 409);
        }

        $subscription = $user->latestSubscription;

        return response()->json([
            'token' => $session['token'],
            'user' => $this->formatUser($user),
            'subscription' => $this->formatSubscription($subscription),
            'device' => $this->formatDevice($session['device']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var UserDevice|null $device */
        $device = $request->attributes->get('current_device');

        if ($device) {
            $device->revoke();
        } else {
            $request->user()?->currentAccessToken()?->delete();
        }

        return response()->json(['message' => 'Déconnexion effectuée.']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $subscription = $user->latestSubscription;

        return response()->json([
            'user' => $this->formatUser($user),
            'subscription' => $this->formatSubscription($subscription),
            'parental' => [
                'enabled' => (bool) $user->parental_enabled,
                'has_pin' => filled($user->parental_pin),
            ],
            'catalog_version' => (int) AppSetting::getValue('catalog_version', 1),
            'max_devices' => AppSetting::maxDevicesPerUser(),
            'announcement' => [
                'enabled' => (bool) AppSetting::getValue('announcement_enabled', true),
                'title' => (string) AppSetting::getValue('announcement_title', 'Bienvenue sur Visio TV'),
                'message' => (string) AppSetting::getValue('announcement_message', 'Profitez de toutes vos chaînes en direct sur téléphone, Android TV et PC.'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'is_active' => (bool) $user->is_active,
            'parental_enabled' => (bool) $user->parental_enabled,
            'has_parental_pin' => filled($user->parental_pin),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatSubscription(?Subscription $subscription): ?array
    {
        if (! $subscription) {
            return null;
        }

        return [
            'id' => $subscription->id,
            'status' => $subscription->status->value,
            'status_label' => $subscription->status->label(),
            'plan_name' => $subscription->plan?->name ?? 'Essai gratuit',
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
            'days_remaining' => $subscription->daysRemaining(),
            'can_watch' => $subscription->canWatch(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDevice(UserDevice $device): array
    {
        return [
            'id' => $device->id,
            'device_id' => $device->device_id,
            'device_name' => $device->device_name,
            'platform' => $device->platform->value,
            'platform_label' => $device->platform->label(),
            'app_version' => $device->app_version,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
        ];
    }
}
