<?php

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['total_cents' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }
}
