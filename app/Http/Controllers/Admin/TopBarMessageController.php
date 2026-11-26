<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TopBarMessage;
use App\Support\InlineHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TopBarMessageController extends Controller
{
    public function index(): View
    {
        return view('admin.topbar.index', [
            'messages' => TopBarMessage::query()->ordered()->get(),
            'totalMessages' => TopBarMessage::count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.topbar.form', [
            'message' => new TopBarMessage(['is_active' => true]),
            'action' => route('admin.topbar.store'),
            'method' => 'POST',
            'title' => __('admin.topbar.create_title'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        TopBarMessage::create([
            'content' => $data['content'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'position' => (TopBarMessage::max('position') ?? -1) + 1,
        ]);

        return redirect()
            ->route('admin.topbar.index')
            ->with('status', __('admin.flash.topbar_created'));
    }

    public function edit(TopBarMessage $message): View
    {
        return view('admin.topbar.form', [
            'message' => $message,
            'action' => route('admin.topbar.update', $message),
            'method' => 'PUT',
            'title' => __('admin.topbar.edit_title'),
        ]);
    }

    public function update(Request $request, TopBarMessage $message): RedirectResponse
    {
        $data = $this->validated($request);

        $message->update([
            'content' => $data['content'],
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        return redirect()
            ->route('admin.topbar.index')
            ->with('status', __('admin.flash.topbar_updated'));
    }

    public function destroy(TopBarMessage $message): RedirectResponse
    {
        $message->delete();

        return redirect()
            ->route('admin.topbar.index')
            ->with('status', __('admin.flash.topbar_deleted'));
    }

    public function move(Request $request, TopBarMessage $message, string $direction): RedirectResponse
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 404);

        DB::transaction(function () use ($message, $direction) {
            $messages = TopBarMessage::query()->ordered()->get()->values();
            $index = $messages->search(fn (TopBarMessage $row) => $row->is($message));
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $messages->count()) {
                return;
            }

            $ordered = $messages->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

            foreach ($ordered as $position => $row) {
                if ($row->position !== $position) {
                    $row->update(['position' => $position]);
                }
            }
        });

        return redirect()->route('admin.topbar.index');
    }

    /**
     * @return array{content: string, is_active?: mixed}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:300'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $content = InlineHtml::clean($data['content']);

        if ($content === '') {
            throw ValidationException::withMessages([
                'content' => __('admin.topbar.content_required'),
            ]);
        }

        return [
            'content' => $content,
            'is_active' => $data['is_active'] ?? false,
        ];
    }
}
