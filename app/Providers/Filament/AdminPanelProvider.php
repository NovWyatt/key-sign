<?php

namespace App\Providers\Filament;

use App\Filament\InitialsAvatarProvider;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ProposalPdfController;
use App\Http\Controllers\SpendingReportExportController;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->brandName('Duyệt đề xuất')
            // App nội bộ không gọi font từ CDN bên ngoài; font hệ thống có đủ dấu tiếng Việt
            ->font('system-ui', provider: LocalFontProvider::class)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->login()
            ->profile()
            // Mọi tài khoản phải bật ứng dụng xác thực (TOTP) ngay lần đăng nhập đầu tiên
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->colors([
                'primary' => Color::Indigo,
            ])
            // Chuông thông báo trong ứng dụng; kiểm tra phiếu mới mỗi 30 giây
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            // Route nằm trong panel nên đi qua cùng lớp đăng nhập + 2FA bắt buộc
            ->authenticatedRoutes(function () {
                Route::get('tep/{attachment}', AttachmentController::class)->name('attachments.show');
                Route::get('phieu/{proposal}/pdf', ProposalPdfController::class)->name('proposals.pdf');
                Route::get('bao-cao-chi-tieu/excel', SpendingReportExportController::class)->name('reports.spending.xlsx');
            })
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
