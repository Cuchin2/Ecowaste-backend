<?php

// app/Models/Category.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'parent_id', 'level', 'order', 'is_active', 'image'];

    protected $casts = [
    'is_active' => 'boolean',
    'image' => 'string',
];

    // Relación con el padre
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    // Relación con los hijos
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('order');
    }

    // Recursivo para obtener todos los descendientes (opcional)
    public function allChildren()
    {
        return $this->children()->with('allChildren');
    }

    // Scope para categorías raíz (primer nivel)
    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }
    /**
     * Construye la cadena de ancestros desde la raíz hasta la categoría actual.
     * Ejemplo: [["label" => "Abarrotes", "slug" => "abarrotes"], ["label" => "Lácteos", "slug" => "lacteos"]]
     */
    private function getCategoryBreadcrumb(Category $category): array
    {
        $chain = [];
        $current = $category;

        while ($current) {
            array_unshift($chain, [
                'label' => $current->name,
                'slug'  => $current->slug,
            ]);
            $current = $current->parent;
        }

        return $chain;
    }
}