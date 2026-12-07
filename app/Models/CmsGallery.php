<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CmsGallery extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'title_km',
        'alt',
        'alt_km',
        'src',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function ensureDefaults(): void
    {
        if (self::count() > 0) {
            return;
        }

        $defaults = [
            ['title' => 'Deluxe King Room', 'title_km' => 'បន្ទប់ Deluxe King', 'alt' => 'Warm wood finishes and ambient lighting', 'alt_km' => 'ការរចនាបែបឈើដ៏កក់ក្តៅ និងភ្លើងបំភ្លឺទំនើប', 'src' => '', 'sort_order' => 1, 'is_active' => true],
            ['title' => 'Grand Lobby', 'title_km' => 'ឡប់ប៊ីធំ', 'alt' => 'Welcoming reception and lounge', 'alt_km' => 'កន្លែងទទួលភ្ញៀវដ៏ប្រណិត និងកន្លែងសម្រាក', 'src' => '', 'sort_order' => 2, 'is_active' => true],
            ['title' => 'Khmer & International Dining', 'title_km' => 'ភោជនីយដ្ឋានខ្មែរ និងអន្តរជាតិ', 'alt' => 'Fresh seasonal cuisine', 'alt_km' => 'ម្ហូបអាហារស្រស់ៗប្រចាំរដូវកាល', 'src' => '', 'sort_order' => 3, 'is_active' => true],
            ['title' => 'Outdoor Infinity Pool', 'title_km' => 'អាងហែលទឹកក្រៅអគារ', 'alt' => 'Relaxing poolside loungers', 'alt_km' => 'កន្លែងសម្រាកមាត់អាងហែលទឹក', 'src' => '', 'sort_order' => 4, 'is_active' => true],
            ['title' => 'Executive Suite', 'title_km' => 'បន្ទប់ Executive Suite', 'alt' => 'Spacious living area with city view', 'alt_km' => 'បន្ទប់ធំទូលាយជាមួយទេសភាពក្រុង', 'src' => '', 'sort_order' => 5, 'is_active' => true],
            ['title' => 'Battambang Riverside Views', 'title_km' => 'ទេសភាពមាត់ស្ទឹងបាត់ដំបង', 'alt' => 'Scenic sunset panorama', 'alt_km' => 'ទេសភាពថ្ងៃលិចដ៏ស្រស់ស្អាត', 'src' => '', 'sort_order' => 6, 'is_active' => true],
        ];

        foreach ($defaults as $item) {
            self::create($item);
        }
    }
}
