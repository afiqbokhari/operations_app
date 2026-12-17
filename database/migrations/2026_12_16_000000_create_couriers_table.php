<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->nullable();
            $table->date('date_handed');
            $table->foreignId('matter_id')->nullable()->constrained('front_desk_matters')->onDelete('restrict');
            $table->string('case_reference', 20)->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('front_desk_contacts')->onDelete('restrict');
            $table->string('address_to');
            $table->json('doc_type');
            $table->text('details')->nullable();
            $table->string('courier_company')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('handed_by')->nullable()->constrained('users')->onDelete('restrict');
            $table->foreignId('processed_by')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->onDelete('restrict');
            $table->softDeletes();
            $table->timestamps();

            $table->index('date_handed');
            $table->index('status');
            $table->index('courier_company');
            $table->index('tracking_number');
            $table->index('matter_id');
            $table->index('contact_id');
            $table->index('handed_by');
            $table->index('logged_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('couriers');
    }
};
