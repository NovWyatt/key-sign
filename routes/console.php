<?php

use Illuminate\Support\Facades\Schedule;

// Mỗi đêm tính lại chuỗi băm nhật ký duyệt; trên máy chủ systemd timer gọi schedule:run mỗi phút (xem deploy/)
Schedule::command('approvals:verify')->dailyAt('02:00')->timezone('Asia/Ho_Chi_Minh');
