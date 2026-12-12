<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Mary-compatible toaster that lives in the browser Top Layer so it paints
 * above overlay shelves (`dialog.showModal()`), and supports notification links.
 */
class Toast extends Component
{
    public function __construct(
        public string $position = 'toast-top toast-end',
    ) {}

    public function render(): View
    {
        return view('components.toast');
    }
}
