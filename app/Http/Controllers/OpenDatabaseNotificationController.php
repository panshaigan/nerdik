<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Notifications\OpenDatabaseNotification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class OpenDatabaseNotificationController extends Controller
{
    public function __invoke(
        Request $request,
        string $notification,
        OpenDatabaseNotification $opener,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return redirect()->to($opener->destinationAfterMarkingRead($user, $notification));
    }
}
