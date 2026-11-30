<?php

namespace App\Livewire\Inbox;

use App\Models\AdminInboxItem;
use App\Services\AdminInbox;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin → Messages & Alerts → Inbox (owner 2026-11-30: "every notification should be shown there"). The signed-in
 * admin's own items only — each was written for them because they may open the page it links to. Open marks it read
 * and goes to that page; opening the page any other way marks it read too (AdminInbox::markSeen).
 */
class Index extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    public string $kind = '';

    public bool $unreadOnly = false;

    public function updatingKind(): void
    {
        $this->resetPage();
    }

    public function updatingUnreadOnly(): void
    {
        $this->resetPage();
    }

    private function mine()
    {
        return AdminInboxItem::query()->where('user_id', auth()->id());
    }

    public function open(int $id)
    {
        $item = $this->mine()->findOrFail($id);
        if ($item->read_at === null) {
            $item->update(['read_at' => now()]);
        }

        // A relative url written by AdminInbox::deliver(); never anything else.
        return $this->redirect(str_starts_with($item->url, '/') ? $item->url : route('admin.inbox'));
    }

    public function markRead(int $id): void
    {
        $this->mine()->whereKey($id)->unread()->update(['read_at' => now()]);
    }

    public function markAllRead()
    {
        $this->mine()->unread()->update(['read_at' => now()]);

        // Reload so the red counts in the menu clear too.
        return $this->redirect(route('admin.inbox'));
    }

    public function render()
    {
        $counts = $this->mine()->unread()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind')->map(fn ($n) => (int) $n);

        $items = $this->mine()
            ->when(array_key_exists($this->kind, AdminInbox::KINDS), fn ($q) => $q->where('kind', $this->kind))
            ->when($this->unreadOnly, fn ($q) => $q->unread())
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.inbox.index', [
            'items' => $items,
            'kinds' => AdminInbox::KINDS,
            'unreadByKind' => $counts,
            'unreadTotal' => $counts->sum(),
        ])->layout('layouts.admin', ['title' => 'Inbox']);
    }
}
