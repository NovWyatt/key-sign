<?php

use App\Http\Controllers\VerifyPrintController;
use Illuminate\Support\Facades\Route;

// Giao diện do Filament phục vụ ngay tại "/"; route cần đăng nhập (tải file, in PDF) nằm trong AdminPanelProvider.

// Trang mở khi quét QR trên bản in phiếu: công khai, nên giới hạn số lần gọi
Route::get('kiem-tra/{hash}', VerifyPrintController::class)
    ->where('hash', '[0-9a-f]{64}')
    ->middleware('throttle:30,1')
    ->name('proposals.verify');
