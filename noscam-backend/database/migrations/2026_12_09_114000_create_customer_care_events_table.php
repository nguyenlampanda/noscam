<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_care_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('event_key', 191)->unique();
            $table->string('event_type', 60);

            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            $table->string('title', 180);
            $table->text('message');

            $table->boolean('is_notification')->default(true);

            $table->timestamp('occurred_at');
            $table->timestamp('read_at')->nullable();

            $table->timestamps();

            $table->index(
                ['user_id', 'is_notification', 'read_at', 'id'],
                'care_user_unread_idx'
            );

            $table->index(
                ['user_id', 'subject_type', 'subject_id', 'id'],
                'care_user_subject_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_care_events');
    }
};
