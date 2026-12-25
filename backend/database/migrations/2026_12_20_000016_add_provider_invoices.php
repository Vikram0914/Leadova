<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('provider_invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('recorded_by');
            $table->string('provider_key', 60);
            $table->date('period_start');
            $table->string('invoice_reference', 160);
            $table->char('source_currency', 3);
            $table->decimal('source_amount', 12, 4);
            $table->decimal('conversion_to_inr', 16, 8);
            $table->decimal('amount_inr', 12, 4);
            $table->string('source_note', 500);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'provider_key', 'period_start', 'invoice_reference'], 'uq_provider_invoice');
            $table->index(['workspace_id', 'period_start'], 'idx_invoice_period');
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('provider_invoices'); }
};
