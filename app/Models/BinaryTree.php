<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BinaryTree extends Model
{
    use HasFactory;

    protected $table = 'binary_tree';

    protected $fillable = [
        'user_id',
        'parent_id',
        'position',
        'level',
        'personal_volume',
        'left_volume',
        'right_volume',
    ];

    protected $casts = [
        'personal_volume' => 'decimal:2',
        'left_volume' => 'decimal:2',
        'right_volume' => 'decimal:2',
    ];

    /**
     * The user this node belongs to.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The sponsor's node (parent in the binary tree).
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * All direct children of this node.
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The left child of this node, if any.
     */
    public function leftChild(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('position', 'left');
    }

    /**
     * The right child of this node, if any.
     */
    public function rightChild(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('position', 'right');
    }

    /**
     * Whether this node is the root of the tree.
     */
    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Whether a left child already exists.
     */
    public function hasLeftChild(): bool
    {
        return $this->children()->where('position', 'left')->exists();
    }

    /**
     * Whether a right child already exists.
     */
    public function hasRightChild(): bool
    {
        return $this->children()->where('position', 'right')->exists();
    }
}
