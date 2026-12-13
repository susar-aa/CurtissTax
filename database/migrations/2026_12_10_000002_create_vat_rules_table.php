<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('vat_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 150);
            $table->string('category', 40)->index(); // standard, financial_services, zero_rated, exempt, out_of_scope
            $table->string('supply_type', 40)->default('goods_and_services'); // goods_and_services, financial_services, all
            $table->decimal('rate', 5, 2)->default(0.00);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('legal_reference', 255);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['category', 'is_active', 'effective_from', 'effective_to'], 'vat_rules_lookup_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('vat_rules');
    }
};
