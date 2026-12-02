<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\AccountAccessRevoker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
            app(AccountAccessRevoker::class)->account($user);
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            abort(403, 'Tài khoản đã bị khóa.');
        }

        return $next($request);
    }
}
