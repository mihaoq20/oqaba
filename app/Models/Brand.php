<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'logo', 'description', 'is_active'];

    /**
     * Get the categories for this brand.
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }
}
