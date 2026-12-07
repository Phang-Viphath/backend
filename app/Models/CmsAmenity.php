<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CmsAmenity extends Model
{
    use HasFactory;

    protected $fillable = [
        'icon',
        'title',
        'title_km',
        'desc',
        'desc_km',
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
            ['icon' => 'pool', 'title' => 'Infinity Swimming Pool', 'title_km' => 'អាងហែលទឹក', 'desc' => 'Temperature-controlled outdoor pool open daily from 6 AM to 9 PM.', 'desc_km' => 'អាងហែលទឹកក្រៅអគារបើកជារៀងរាល់ថ្ងៃពីម៉ោង ៦ ព្រឹក ដល់ ៩ យប់។', 'sort_order' => 1, 'is_active' => true],
            ['icon' => 'spa', 'title' => 'Wellness & Spa', 'title_km' => 'ស្ប៉ា និងសុខុមាលភាព', 'desc' => 'Traditional Khmer massage, aromatherapy, and steam room.', 'desc_km' => 'ម៉ាស្សាបែបខ្មែរបុរាណ ស្ទីម និងសេវាថែរក្សាសុខភាព។', 'sort_order' => 2, 'is_active' => true],
            ['icon' => 'fitness_center', 'title' => 'Fitness Center', 'title_km' => 'ក្លឹបហាត់ប្រាណ', 'desc' => 'Modern cardio machines and free weights available 24/7.', 'desc_km' => 'បំពាក់ដោយឧបករណ៍ហាត់ប្រាណទំនើប បើក ២៤ ម៉ោង។', 'sort_order' => 3, 'is_active' => true],
            ['icon' => 'restaurant', 'title' => 'All-Day Dining', 'title_km' => 'ភោជនីយដ្ឋាន', 'desc' => 'Authentic Battambang dishes and international breakfast buffet.', 'desc_km' => 'ម្ហូបខ្មែរដើម និងអាហារពេលព្រឹកប៊ូហ្វេអន្តរជាតិ។', 'sort_order' => 4, 'is_active' => true],
            ['icon' => 'local_bar', 'title' => 'Skyline Lounge & Bar', 'title_km' => 'បារ និងកន្លែងសម្រាក', 'desc' => 'Craft cocktails, specialty coffee, and evening acoustic music.', 'desc_km' => 'ភេសជ្ជៈពិសេស កាហ្វេឆ្ងាញ់ៗ និងតន្ត្រីពេលល្ងាច។', 'sort_order' => 5, 'is_active' => true],
            ['icon' => 'wifi', 'title' => 'High-Speed Wi-Fi', 'title_km' => 'អ៊ីនធឺណិត Wi-Fi ល្បឿនលឿន', 'desc' => 'Complimentary fiber internet across all rooms and public spaces.', 'desc_km' => 'ភ្ជាប់អ៊ីនធឺណិតល្បឿនលឿនឥតគិតថ្លៃគ្រប់បន្ទប់ និងកន្លែងទូទៅ។', 'sort_order' => 6, 'is_active' => true],
        ];

        foreach ($defaults as $item) {
            self::create($item);
        }
    }
}
