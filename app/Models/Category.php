<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name'
    ];

    /**
     * Keep the original letter case while storing a normalized key.
     */
    public function setNameAttribute(string $value): void
    {
        $name = trim($value);

        $this->attributes['name'] = $name;
        $this->attributes['name_key'] = hash(
            'sha256',
            Str::lower($name)
        );
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
