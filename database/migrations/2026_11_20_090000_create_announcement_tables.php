<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Announcements mirrored from the AccountManager (ANNOUNCEMENTS_DRIVER=account-manager, App\Announcements).
     * announcement_reads: read/dismissed per user. announcement_deliveries: push/email per user, once.
     */
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->uuid('account_manager_uuid')->unique();
            $table->string('type', 20);
            $table->json('title');
            $table->json('body_html');
            $table->json('excerpt');
            $table->json('channels');
            $table->string('link', 2048)->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->timestamp('publish_at')->index();
            $table->timestamp('expires_at')->nullable();
            // updated_at of the AccountManager: an unchanged copy is not written again.
            $table->timestamp('remote_updated_at')->nullable();
            // Claimed once per channel (also by overlapping runs), see AnnouncementDelivery::dispatch().
            $table->timestamp('push_sent_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'user_id']);
        });

        Schema::create('announcement_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10);
            $table->string('batch', 100)->index();
            // pending (claimed), sent, failed
            $table->string('status', 10)->default('pending');
            $table->timestamps();
            $table->unique(['announcement_id', 'user_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_deliveries');
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
