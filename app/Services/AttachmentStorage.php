<?php

namespace App\Services;

use App\Exceptions\ProposalException;
use App\Models\Proposal;
use App\Models\ProposalAttachment;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Nhận một file đã được lưu tạm vào disk private và biến nó thành file đính kèm của phiếu.
 * Kiểm tra lại từ đầu, không tin vào trình duyệt: đuôi file phải khớp MIME đọc từ NỘI DUNG,
 * và file có bất kỳ vấn đề gì thì bị xóa khỏi disk ngay.
 */
final class AttachmentStorage
{
    /** @param  string  $path  đường dẫn tương đối trên disk đã cấu hình */
    public function register(Proposal $proposal, User $uploader, string $path, string $originalName, string $kind = 'quotation'): ProposalAttachment
    {
        $disk = Storage::disk(config('key-sign.attachments.disk'));

        try {
            return $this->validated($proposal, $uploader, $disk, $path, $originalName, $kind);
        } catch (\Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
    }

    private function validated(Proposal $proposal, User $uploader, $disk, string $path, string $originalName, string $kind): ProposalAttachment
    {
        if (! $disk->exists($path)) {
            throw new ProposalException('Không tìm thấy file vừa tải lên.');
        }

        $name = $this->cleanName($originalName);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $allowed = config('key-sign.attachments.types');

        if (! isset($allowed[$extension])) {
            throw new ProposalException('Chỉ nhận file '.implode(', ', array_keys($allowed)).'.');
        }

        $mime = $disk->mimeType($path);
        if (! in_array($mime, $allowed[$extension], true)) {
            throw new ProposalException("Nội dung file không đúng định dạng .{$extension}.");
        }

        $size = $disk->size($path);
        if ($size === 0 || $size > config('key-sign.attachments.max_kb') * 1024) {
            throw new ProposalException('File rỗng hoặc vượt quá '.(config('key-sign.attachments.max_kb') / 1024).' MB.');
        }

        // Băm từ chính file đã lưu, để SHA-256 trong nhật ký là của file thật
        $stream = $disk->readStream($path);
        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);

        // Chuyển khỏi thư mục tạm vào thư mục riêng của phiếu
        $target = "proposals/{$proposal->id}/".basename($path);
        if ($target !== $path) {
            $disk->move($path, $target);
        }

        try {
            return ProposalAttachment::create([
                'proposal_id' => $proposal->id,
                'kind' => in_array($kind, ['quotation', 'other'], true) ? $kind : 'other',
                'path' => $target,
                'original_name' => $name,
                'mime' => $mime,
                'size' => $size,
                'sha256' => hash_final($context),
                'uploaded_by' => $uploader->id,
            ]);
        } catch (\Throwable $e) {
            $disk->delete($target);

            throw $e;
        }
    }

    /** Bỏ đường dẫn và ký tự điều khiển; giữ nguyên dấu tiếng Việt. */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return mb_substr(trim($name), 0, 200);
    }
}
