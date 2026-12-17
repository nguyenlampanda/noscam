<?php

namespace App\Http\Controllers\Api;

use App\Services\SeoAutomation\AutomationRuntime;
use App\Services\SeoAutomation\ManualPublication;
use App\Services\SeoAutomation\RuntimeStore;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class AdminSeoAutomationController
{
    public function review(Request $request, ManualPublication $service, string $id, string $action)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $request->validate(['digest' => ['required', 'string', 'size:64'], 'confirmed' => ['accepted']]);
        try {
            $draft = $service->apply($id, $action, $request->user()->getKey(), $request->input('digest'));

            return response()->json($draft + ['digest' => ManualPublication::digest($draft)], 200, ['Cache-Control' => 'private, no-store']);
        } catch (HttpExceptionInterface $e) {
            return response()->json(['message' => 'Đã chặn thao tác. Kiểm tra quyền, trạng thái và phiên bản.'], $e->getStatusCode());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            return response()->json(['message' => 'Không thể xác nhận thay đổi. Kiểm tra lịch sử trước khi thử lại.'], 503);
        }
    }

    public function __invoke(Request $request, AutomationRuntime $runtime, RuntimeStore $store, ?string $id = null)
    {
        abort_unless($request->user()->isAdmin(), 403);
        try {
            if ($request->isMethod('post')) {
                $store->pause();
            }
            if ($id) {
                $state = $store->read();
                ManualPublication::reconcile($state);
                $data = $state['drafts'][$id] ?? null;
            } else {
                $data = $runtime->status();
            }

            if ($id && $data) {
                $data['digest'] = ManualPublication::digest($data);
            }

            return response()->json($data, $data === null ? 404 : 200, ['Cache-Control' => 'private, no-store']);
        } catch (\Throwable) {
            return response()->json(['message' => 'Không thể đọc hoặc ghi trạng thái SEO.'], 503);
        }
    }
}
