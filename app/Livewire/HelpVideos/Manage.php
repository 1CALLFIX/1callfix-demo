<?php

namespace App\Livewire\HelpVideos;

use App\Models\HelpVideo;
use App\Services\ActivityLogger;
use App\Support\HelpVideos;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Admin → Website & Pages → How-to videos (owner 2026-12-02). Paste a YouTube link, pick who it is for (customers,
 * partners, riders), the topic and the language. Nothing is uploaded to 1CallFix: the video stays on YouTube, so the
 * app stays light. Shown on /videos and in the partner and rider apps.
 */
class Manage extends Component
{
    #[Url(as: 'for')]
    public string $audience = 'customer';

    public ?int $editingId = null;

    public string $topic = '';

    public string $title = '';

    public string $link = '';

    public string $language = 'en';

    public string $notice = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
        if (! in_array($this->audience, HelpVideos::AUDIENCES, true)) {
            $this->audience = 'customer';
        }
        $this->topic = HelpVideos::TOPICS[$this->audience][0];
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasPermissionAnywhere('site_controls.manage'), 403, 'You do not have permission to change the how-to videos.');
    }

    public function updatedAudience(): void
    {
        $this->audience = in_array($this->audience, HelpVideos::AUDIENCES, true) ? $this->audience : 'customer';
        $this->cancel();
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'title', 'link', 'notice');
        $this->language = 'en';
        $this->topic = HelpVideos::TOPICS[$this->audience][0];
        $this->resetValidation();
    }

    /** The id of what is pasted so far, for the preview picture (null while it is not a YouTube link). */
    public function getPreviewIdProperty(): ?string
    {
        return HelpVideos::youtubeId($this->link);
    }

    public function save(): void
    {
        $this->authorizeAdmin();
        $this->validate([
            'topic' => ['required', Rule::in(HelpVideos::TOPICS[$this->audience])],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'link' => ['required', 'string', 'max:300', function ($attr, $value, $fail) {
                if (! HelpVideos::youtubeId($value)) {
                    $fail('Paste a YouTube link (for example https://youtu.be/...).');
                }
            }],
            'language' => ['required', Rule::in(array_keys(HelpVideos::LANGUAGES))],
        ], [], ['link' => 'YouTube link']);

        $data = ['audience' => $this->audience, 'topic' => $this->topic, 'title' => trim($this->title), 'youtube_id' => HelpVideos::youtubeId($this->link), 'language' => $this->language];
        if ($this->editingId) {
            $video = HelpVideo::findOrFail($this->editingId);
            $before = $video->only(array_keys($data));
            $video->update($data);
            ActivityLogger::logModel(auth()->user(), $video, 'How-to video changed', ['before' => $before, 'after' => $video->only(array_keys($data))]);
            $this->notice = 'Saved.';
        } else {
            $video = HelpVideo::create($data + [
                'created_by' => auth()->id(), 'is_active' => true,
                'sort_order' => (int) HelpVideo::where('audience', $this->audience)->where('topic', $this->topic)->max('sort_order') + 1,
            ]);
            ActivityLogger::logModel(auth()->user(), $video, 'How-to video added', $data);
            $this->notice = 'Added. It shows on the Videos page now.';
        }
        $notice = $this->notice;
        $this->cancel();
        $this->notice = $notice;
    }

    public function edit(int $id): void
    {
        $video = HelpVideo::where('audience', $this->audience)->findOrFail($id);
        $this->editingId = $video->id;
        $this->topic = $video->topic;
        $this->title = $video->title;
        $this->link = $video->watchUrl();
        $this->language = $video->language;
        $this->notice = '';
    }

    public function toggle(int $id): void
    {
        $this->authorizeAdmin();
        $video = HelpVideo::findOrFail($id);
        $video->update(['is_active' => ! $video->is_active]);
        ActivityLogger::logModel(auth()->user(), $video, $video->is_active ? 'How-to video switched on' : 'How-to video switched off');
    }

    /** Move a video up or down within its topic. */
    public function move(int $id, int $step): void
    {
        $this->authorizeAdmin();
        $video = HelpVideo::findOrFail($id);
        $siblings = HelpVideo::where('audience', $video->audience)->where('topic', $video->topic)->orderBy('sort_order')->orderBy('id')->get()->values();
        $i = $siblings->search(fn ($v) => $v->id === $video->id);
        $j = $i + ($step < 0 ? -1 : 1);
        if ($j < 0 || $j >= $siblings->count()) {
            return;
        }
        $ordered = $siblings->all();
        [$ordered[$i], $ordered[$j]] = [$ordered[$j], $ordered[$i]];
        foreach ($ordered as $n => $v) {
            $v->update(['sort_order' => $n + 1]);
        }
    }

    public function delete(int $id): void
    {
        $this->authorizeAdmin();
        $video = HelpVideo::findOrFail($id);
        ActivityLogger::logModel(auth()->user(), $video, 'How-to video deleted', $video->only(['audience', 'topic', 'title', 'youtube_id', 'language']));
        $video->delete();
        if ($this->editingId === $id) {
            $this->cancel();
        }
        $this->notice = 'Deleted. The video is still on YouTube.';
    }

    public function render()
    {
        $order = array_flip(HelpVideos::TOPICS[$this->audience]);

        return view('livewire.help-videos.manage', [
            'topics' => HelpVideos::topics($this->audience),
            'videos' => HelpVideo::where('audience', $this->audience)->get()
                ->sortBy(fn ($v) => [$order[$v->topic] ?? 999, $v->sort_order, $v->id])->groupBy('topic'),
            'counts' => HelpVideo::selectRaw('audience, count(*) as n')->groupBy('audience')->pluck('n', 'audience'),
        ])->layout('layouts.admin', ['title' => 'How-to videos']);
    }
}
