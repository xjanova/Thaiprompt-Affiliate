<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🗂️ หมวดหลักสูตรห้องเรียน
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $icon อีโมจิ
 * @property int $sort_order
 * @property bool $is_active
 */
class ClassroomCategory extends Model
{
    protected $table = 'classroom_categories';

    protected $fillable = ['name', 'slug', 'icon', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function courses(): HasMany
    {
        return $this->hasMany(ClassroomCourse::class, 'category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
