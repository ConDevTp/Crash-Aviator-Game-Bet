<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class 2025_09_14_000000_create_users_table extends Migration
{
    public function up()
    {
        Schema::create('2025_09_14_000000_create_users_table', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
