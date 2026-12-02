<?php

namespace Database\Factories\Catalog;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Attachment> */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    public function definition(): array
    {
        return ['owner_user_id' => User::factory(), 'site_id' => null, 'purpose' => 'PRODUCT_IMAGE', 'disk' => 'local',
            'path' => 'catalog/'.Str::uuid().'.png', 'mime_type' => 'image/png', 'size' => 100];
    }
}
