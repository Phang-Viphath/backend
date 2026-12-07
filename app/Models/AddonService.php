<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AddonService extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name_en',
        'name_km',
        'desc_en',
        'desc_km',
        'price',
        'per_night',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'price' => 'float',
        'per_night' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function ensureDefaults(): void
    {
        if (self::count() > 0) {
            return;
        }

        $defaults = [
            [
                'slug' => 'breakfast',
                'name_en' => 'Buffet Breakfast',
                'name_km' => 'អាហារពេលព្រឹកប៊ូហ្វេ',
                'desc_en' => 'International & local morning buffet spread',
                'desc_km' => 'អាហារពេលព្រឹកបែបអន្តរជាតិ និងម្ហូបខ្មែរ',
                'price' => 5.00,
                'per_night' => true,
                'icon' => 'restaurant',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'shuttle',
                'name_en' => 'Airport / Station Shuttle',
                'name_km' => 'សេវាទទួលពីព្រលាន / ស្ថានីយ',
                'desc_en' => 'Private air-conditioned pickup service on arrival',
                'desc_km' => 'រថយន្តឯកជនត្រជាក់ទទួលពេលមកដល់',
                'price' => 15.00,
                'per_night' => false,
                'icon' => 'airport_shuttle',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'slug' => 'welcome_wine',
                'name_en' => 'Welcome Wine & Fruits',
                'name_km' => 'ស្រាក្រហម & ផ្លែឈើស្វាគមន៍',
                'desc_en' => 'Seasonal fruit plate and bottle of red wine',
                'desc_km' => 'ផ្លែឈើតាមរដូវ និងស្រាក្រហម ១ ដប',
                'price' => 10.00,
                'per_night' => false,
                'icon' => 'wine_bar',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'slug' => 'late_checkout',
                'name_en' => 'Late Check-out till 2:00 PM',
                'name_km' => 'ពន្យារពេលចេញដល់ម៉ោង ២ រសៀល',
                'desc_en' => 'Relax longer with 2 hours extended stay',
                'desc_km' => 'សម្រាកបន្ថែម ២ ម៉ោងទៀត',
                'price' => 8.00,
                'per_night' => false,
                'icon' => 'schedule',
                'sort_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($defaults as $item) {
            self::create($item);
        }
    }
}
