<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\HasPageMeta;
use Illuminate\Http\Resources\Json\ResourceCollection;

class AdminUserCollection extends ResourceCollection
{
    use HasPageMeta;

    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = AdminUserResource::class;
}
