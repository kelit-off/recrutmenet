<div x-data="{ open: false }" class="relative" wire:poll.60s>
    <button type="button" @click="open = !open" :aria-expanded="open"
            aria-label="Notifications{{ $this->unreadCount ? ' ('.$this->unreadCount.' nouvelle'.($this->unreadCount > 1 ? 's' : '').')' : '' }}"
            class="relative flex h-11 w-11 cursor-pointer items-center justify-center rounded-lg hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="#344054" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
        @if ($this->unreadCount)
            <span class="absolute top-2 right-2 h-2 w-2 rounded-full bg-[#d92d20]"></span>
        @endif
    </button>

    <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false"
         class="absolute right-0 z-30 mt-2 w-[min(22rem,calc(100vw-2rem))] rounded-xl border border-line bg-white shadow-lg">
        <div class="flex items-center justify-between border-b border-line-soft px-4 py-3">
            <span class="text-sm font-semibold">Notifications</span>
            @if ($this->unreadCount)
                <button type="button" wire:click="markAllAsRead" class="cursor-pointer text-xs font-semibold text-accent hover:text-accent-dark">Tout marquer comme lu</button>
            @endif
        </div>
        <ul class="max-h-96 divide-y divide-line-soft overflow-y-auto">
            @forelse ($this->notifications as $notification)
                <li>
                    <button type="button" wire:click="open('{{ $notification->id }}')"
                            class="flex w-full cursor-pointer gap-3 px-4 py-3 text-left hover:bg-canvas">
                        <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-accent' => $notification->unread(), 'bg-transparent' => $notification->read()])></span>
                        <span class="flex min-w-0 flex-col gap-0.5">
                            <span class="text-sm font-semibold">{{ $notification->data['title'] ?? 'Notification' }}</span>
                            @if (! empty($notification->data['body']))
                                <span class="text-[13px] leading-snug text-body">{{ $notification->data['body'] }}</span>
                            @endif
                            <span class="text-xs text-muted">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-muted">Aucune notification pour le moment.</li>
            @endforelse
        </ul>
    </div>
</div>
