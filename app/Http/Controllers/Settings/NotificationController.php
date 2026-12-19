<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\NotificationPreferencesRequest;
use App\Models\User;
use App\Notifications\Preferences;
use App\Notifications\PreferencesView;
use App\Notifications\Push\WebPush;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * J2 (PLT-01): qué avisos recibe cada persona, por correo y por push.
 */
final class NotificationController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            ...PreferencesView::of($this->user($request)),
            'web_push' => WebPush::config(),
        ]);
    }

    public function update(NotificationPreferencesRequest $request): RedirectResponse
    {
        Preferences::save($this->user($request), $request->preferences());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferencias guardadas.')]);

        return to_route('notifications.edit');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
