<?php

use Illuminate\Support\Facades\Schedule;

// Mỗi đêm tính lại chuỗi băm nhật ký duyệt; cần chạy "php artisan schedule:work" (hoặc cron) trên máy chủ
Schedule::command('approvals:verify')->dailyAt('02:00');
