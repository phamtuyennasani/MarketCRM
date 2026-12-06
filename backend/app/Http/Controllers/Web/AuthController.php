<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\AuthController as OfficeAuthController;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class AuthController extends Controller
{
    private const RESET_LINK_STATUS = 'Nếu email khớp với tài khoản đang hoạt động, hệ thống sẽ gửi liên kết đặt lại mật khẩu. Hãy kiểm tra cả thư mục thư rác và thử lại sau vài phút nếu chưa nhận được email.';

    public function loginPage(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request, OfficeAuthController $officeAuth): RedirectResponse
    {
        // Keep the same account checks, username normalization, and session
        // regeneration as the Office API, without issuing mobile credentials.
        $officeAuth->login($request);

        return redirect()->intended(route('home'));
    }

    public function forgotPasswordPage(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        try {
            Password::sendResetLink(['email' => $data['email'], 'is_active' => true]);
        } catch (TransportExceptionInterface $error) {
            // Do not expose whether this address matched an account when the
            // mail transport is unavailable, or log reset URLs and addresses.
            Log::warning('Password reset mail transport failed.', ['exception_type' => $error::class]);
        }

        // The same response covers unknown, locked, and recently requested
        // accounts, so this form does not reveal the account directory.
        return back()->with('status', self::RESET_LINK_STATUS);
    }

    public function resetPasswordPage(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => is_string($request->query('email')) ? $request->query('email') : '',
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $status = Password::reset([...$data, 'is_active' => true], function (User $user, string $password): void {
            // The model saves within a transaction and revokes existing web
            // sessions, mobile tokens, devices, and remembered logins.
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu một liên kết mới.',
            ]);
        }

        return to_route('login')->with('status', 'Mật khẩu đã được cập nhật. Bạn có thể đăng nhập bằng mật khẩu mới.');
    }

    public function welcome(Request $request, Access $access): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $scope = $access->siteAccess($user, activeOnly: false);
        if ($scope->sitesWith(['reports.view', 'sales.view'])->isNotEmpty()) {
            return app(DashboardPageController::class)->index($request);
        }

        return Inertia::render('Auth/Welcome', [
            'user' => $user->only(['name', 'username', 'email']),
            'canViewStock' => $scope->sitesWith(['stock.view'])->isNotEmpty(),
        ]);
    }

    public function logout(Request $request, OfficeAuthController $officeAuth): RedirectResponse
    {
        $officeAuth->logout($request);

        return to_route('login');
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }
    }
}
