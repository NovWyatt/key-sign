<?php

return [

    /*
    | Tách quyền: một người chỉ được duyệt MỘT cấp trong mỗi lượt nộp của một phiếu.
    | Tắt (false) chỉ khi công ty có cấp duyệt do cùng một người đảm nhiệm.
    */
    'distinct_approvers' => (bool) env('KEY_SIGN_DISTINCT_APPROVERS', true),

    // Chỉ dùng cho DemoSeeder trên máy dev; để trống trên máy chủ thật
    'demo_password' => env('DEMO_PASSWORD'),

    // Tên đơn vị in ở đầu phiếu PDF, ví dụ "CÔNG TY CP QUẢN LÝ BẤT ĐỘNG SẢN ABC"; để trống thì không in
    'organization' => env('KEY_SIGN_ORGANIZATION'),

    'attachments' => [
        // Disk private (storage/app/private), không nằm trong thư mục web
        'disk' => env('KEY_SIGN_ATTACHMENT_DISK', 'local'),
        'max_kb' => 10240,
        // Đuôi file -> các MIME hợp lệ, so với MIME đọc từ NỘI DUNG file
        'types' => [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        ],
        // Loại có thể xem ngay trong trình duyệt; còn lại luôn tải về
        'inline_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
    ],

];
