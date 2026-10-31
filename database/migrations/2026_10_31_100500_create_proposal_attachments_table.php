<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('quotation'); // quotation | other
            $table->string('path'); // đường dẫn trong disk private
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64); // băm lúc tải lên, đưa vào snapshot khi ký
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['proposal_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_attachments');
    }
};
