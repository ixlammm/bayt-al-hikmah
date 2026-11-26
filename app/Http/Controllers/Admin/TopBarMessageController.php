<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TopBarMessage;
use App\Support\InlineHtml;
use App\Support\Markdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TopBarMessageController extends Controller
{
    public function index(): View
    {
        return view('admin.topbar.index');
    }

    public function data(): JsonResponse
    {
        return response()->json(['messages' => $this->payload()]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'messages' => ['present', 'array'],
            'messages.*.markdown' => ['required', 'string', 'max:2000'],
            'messages.*.is_active' => ['nullable', 'boolean'],
        ]);

        $messages = collect($data['messages'])->values();

        foreach ($messages as $index => $message) {
            if (Markdown::toInlineHtml($message['markdown']) === '') {
                throw ValidationException::withMessages([
                    "messages.$index.markdown" => __('admin.topbar.content_required'),
                ]);
            }
        }

        DB::transaction(function () use ($messages) {
            TopBarMessage::query()->delete();

            foreach ($messages as $position => $message) {
                TopBarMessage::create([
                    'markdown' => trim($message['markdown']),
                    'content' => Markdown::toInlineHtml($message['markdown']),
                    'is_active' => (bool) ($message['is_active'] ?? true),
                    'position' => $position,
                ]);
            }
        });

        return response()->json([
            'messages' => $this->payload(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payload(): array
    {
        return TopBarMessage::query()
            ->ordered()
            ->get()
            ->map(fn (TopBarMessage $message) => [
                'id' => $message->id,
                'markdown' => filled($message->markdown)
                    ? $message->markdown
                    : InlineHtml::toMarkdown($message->content),
                'content' => $message->content,
                'is_active' => $message->is_active,
            ])
            ->all();
    }
}
