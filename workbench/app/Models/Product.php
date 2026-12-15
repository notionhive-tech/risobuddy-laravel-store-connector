<?php

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('published', true);
    }
}
