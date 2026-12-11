<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Livewire\Attributes\Locked;

trait CreatorDirectoryViews
{
    #[Locked]
    public string $directoryView = 'list';

    protected function directoryViewActions(): array
    {
        return array_map(fn (string $mode, string $icon) => Action::make($mode.'View')
            ->label(ucfirst($mode))->icon($icon)
            ->color(fn () => $this->directoryView === $mode ? 'primary' : 'gray')
            ->extraAttributes(fn () => ['aria-pressed' => $this->directoryView === $mode ? 'true' : 'false'])
            ->action(fn () => $this->setDirectoryView($mode)), ['cards', 'list'], ['heroicon-o-squares-2x2', 'heroicon-o-bars-3']);
    }

    public function setDirectoryView(string $mode): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        abort_unless(in_array($mode, ['cards', 'list'], true), 422);
        $this->directoryView = $mode;
        // Rebuild only the presentation, preserving active filters, sort and page.
        $this->table = $this->table($this->makeTable());
        $this->flushCachedTableRecords();
    }
}
