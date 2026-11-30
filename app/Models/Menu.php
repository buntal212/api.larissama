<?php

namespace App\Models;

use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['warung_id', 'kategori_menu_id', 'kode', 'nama', 'harga', 'harga_modal', 'gambar', 'deskripsi', 'aktif', 'tersedia'])]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (Menu $menu): void {
            if ($menu->gambar !== null && str_starts_with($menu->gambar, 'menu-images/'.$menu->warung_id.'/')) {
                Storage::disk('public')->delete($menu->gambar);
            }
        });
    }

    public function warung(): BelongsTo
    {
        return $this->belongsTo(Warung::class);
    }

    public function kategoriMenu(): BelongsTo
    {
        return $this->belongsTo(KategoriMenu::class);
    }

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'harga_modal' => 'decimal:2',
            'aktif' => 'boolean',
            'tersedia' => 'boolean',
        ];
    }
}
