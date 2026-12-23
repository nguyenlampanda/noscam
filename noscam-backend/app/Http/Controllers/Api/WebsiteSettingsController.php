<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Settings\WebsiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WebsiteSettingsController extends Controller
{
    public function __construct(
        private readonly WebsiteSettings $settings
    ) {}

    private function requireAdmin(Request $request): int
    {
        $user = $request->user();

        abort_unless($user && $user->isAdmin(), 403);

        return (int) $user->getAuthIdentifier();
    }

    private function respond(mixed $data): JsonResponse
    {
        return (new JsonResponse(['data' => $data]))
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function publicFeatures(
        \App\Services\Settings\WebsiteFeaturePolicy $policy
    ): JsonResponse {
        return $this->respond(
            $policy->publicAvailability()
        );
    }

    public function publicIndex(): JsonResponse
    {
        return $this->respond(
            $this->settings->publicValues()
        );
    }

    public function index(Request $request): JsonResponse
    {
        $this->requireAdmin($request);

        return $this->respond(
            $this->settings->all()
        );
    }

    public function update(
        Request $request,
        string $key
    ): JsonResponse {
        $actorId = $this->requireAdmin($request);

        $validated = $request->validate([
            'value' => ['present'],
            'expected_version' => [
                'required', 'integer', 'min:0',
                'max:9007199254740991',
            ],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Preserve the exact typed JSON setting value.
        // Global input middleware may trim strings or convert
        // an empty string into null. Registry validation remains
        // authoritative for all setting values.
        $value = $validated['value'];

        if ($request->isJson()) {
            $payload = json_decode(
                $request->getContent(),
                true
            );

            if (is_array($payload) &&
                array_key_exists('value', $payload)) {
                $value = $payload['value'];
            }
        }

        return $this->respond(
            $this->settings->update(
                $key,
                $value,
                (int) $validated['expected_version'],
                $actorId,
                $validated['reason']
            )
        );
    }

    public function history(
        Request $request,
        string $key
    ): JsonResponse {
        $this->requireAdmin($request);

        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);

        $history = $this->settings->history($key);

        $history->through(function ($row) {
            $row->before_value = json_decode(
                $row->before_value, true, 512, JSON_THROW_ON_ERROR
            );

            $row->after_value = json_decode(
                $row->after_value, true, 512, JSON_THROW_ON_ERROR
            );

            return $row;
        });

        return $this->respond($history);
    }

    public function restore(
        Request $request,
        string $key
    ): JsonResponse {
        $actorId = $this->requireAdmin($request);

        $validated = $request->validate([
            'revision_id' => [
                'required', 'integer', 'min:1',
                'max:9007199254740991',
            ],
            'expected_version' => [
                'required', 'integer', 'min:0',
                'max:9007199254740991',
            ],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return $this->respond(
            $this->settings->restore(
                $key,
                (int) $validated['revision_id'],
                (int) $validated['expected_version'],
                $actorId,
                $validated['reason']
            )
        );
    }
}
