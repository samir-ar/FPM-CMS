<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSocialLinksToCommunityPostsTable extends Migration
{
    private $columns = ['whatsapp', 'facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube', 'website'];

    public function up()
    {
        Schema::table('community_posts', function (Blueprint $table) {
            foreach ($this->columns as $c) {
                $table->string($c, 255)->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('community_posts', function (Blueprint $table) {
            $table->dropColumn($this->columns);
        });
    }
}
