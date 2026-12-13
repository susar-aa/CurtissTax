<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('tax_invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->string('branch_code', 15)->default('MAIN'); // QQQQ: 1-15 alphanumeric chars
            $table->string('reset_policy', 20)->default('continuous'); // continuous, monthly, yearly
            $table->string('last_period_key', 10)->nullable(); // e.g., 26JUL or 26
            $table->unsignedInteger('next_serial')->default(1);
            $table->tinyInteger('padding_length')->default(1); // e.g., 1 => 26JUL_BR03_1, 5 => 26JUL_BR03_00001
            $table->string('last_issued_number', 40)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'branch_code'], 'tax_seq_biz_branch_uq');
        });

        Schema::create('tax_invoice_number_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->foreignId('sequence_id')->constrained('tax_invoice_sequences')->onDelete('cascade');
            $table->string('serial_number', 40);
            $table->string('period_key', 10);
            $table->string('branch_code', 15);
            $table->unsignedInteger('numeric_serial');
            $table->date('invoice_date');
            $table->foreignId('allocated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['business_id', 'serial_number'], 'tax_num_log_biz_serial_uq');
            $table->index(['business_id', 'invoice_date'], 'tax_num_log_biz_date_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tax_invoice_number_logs');
        Schema::dropIfExists('tax_invoice_sequences');
    }
};
