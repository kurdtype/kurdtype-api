<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\HasPageMeta;
use Illuminate\Http\Resources\Json\ResourceCollection;

class AdminTestCollection extends ResourceCollection
{
    use HasPageMeta;

    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = AdminTestResource::class;
}
