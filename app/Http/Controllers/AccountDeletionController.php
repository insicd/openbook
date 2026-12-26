<?php

namespace App\Http\Controllers;

use App\Application\Services\LocalAccountDeletion;
use App\Domain\Accounts\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AccountDeletionController extends Controller
{
    public function confirm(Request $request, ?User $user = null): View
    {
        $target = $this->target($request, $user);

        return view('settings.delete_account', ['target' => $target, 'admin' => $user !== null]);
    }

    public function destroy(Request $request, LocalAccountDeletion $deletion, ?User $user = null): RedirectResponse
    {
        $target = $this->target($request, $user);
        $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
            'confirm' => ['accepted'],
        ]);
        $deletion->delete($request->user(), $target);

        if ($user !== null) {
            return redirect()->route('admin.users.index')->with('status', __('deletion.done'));
        }

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('deletion.done'));
    }

    private function target(Request $request, ?User $user): User
    {
        if ($user === null) {
            return $request->user();
        }
        abort_if($user->is_admin || $user->is($request->user()), 403);

        return $user;
    }
}
