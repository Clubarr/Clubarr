<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The club (members' posts, comments, reactions and reports), and the site's
 * own look: pictures the admin uploads and pages of their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('club_posts')->cascadeOnDelete(); // a comment
            $table->text('body');
            $table->unsignedInteger('reports')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
            $table->index(['parent_id', 'created_at']);
        });
        Schema::create('club_reports', function (Blueprint $table) {
            $table->foreignId('club_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['club_post_id', 'user_id']);
        });
        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20); // post | message | wish
            $table->unsignedBigInteger('subject_id');
            $table->string('emoji', 8);
            $table->unique(['user_id', 'subject_type', 'subject_id', 'emoji']);
            $table->index(['subject_type', 'subject_id']);
        });
        Schema::create('site_images', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->char('key', 24)->unique();
            $table->string('type', 20);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->longText('body'); // base64, so it is in the database and its backups
            $table->timestamps();
        });
        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 60)->unique();
            $table->text('body');
            $table->boolean('published')->default(false);
            $table->boolean('in_menu')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_pages');
        Schema::dropIfExists('site_images');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('club_reports');
        Schema::dropIfExists('club_posts');
    }
};
