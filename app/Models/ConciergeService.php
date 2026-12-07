<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConciergeService extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'type',
        'icon',
        'title_en',
        'title_km',
        'desc_en',
        'desc_km',
        'placeholder',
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
            ['slug' => 'cleaning', 'type' => 'cleaning', 'icon' => 'cleaning_services', 'title_en' => 'Room Cleaning', 'title_km' => 'សម្អាតបន្ទប់', 'desc_en' => 'Tidy bed, vacuum floor, empty trash', 'desc_km' => 'រៀបចំបន្ទប់ បោសសម្អាត ចាក់សម្រាម', 'placeholder' => 'e.g. Please clean my room at 2:00 PM', 'sort_order' => 1],
            ['slug' => 'dining', 'type' => 'other', 'icon' => 'restaurant', 'title_en' => 'In-Room Dining & Minibar', 'title_km' => 'សេវាកម្មអាហារ & មីនីបារ', 'desc_en' => 'Hot meals, drinks, snacks & minibar refills', 'desc_km' => 'កុម្ម៉ង់ម្ហូប ភេសជ្ជៈ អាហារសម្រន់ និងបំពេញមីនីបារ', 'placeholder' => 'e.g. 2x Iced Coffee, Fried Rice, or minibar refill', 'sort_order' => 2],
            ['slug' => 'towels', 'type' => 'amenities', 'icon' => 'dry_cleaning', 'title_en' => 'Extra Towels & Linens', 'title_km' => 'កន្សែង & ភួយបន្ថែម', 'desc_en' => 'Fresh bath towels, hand towels, pillow', 'desc_km' => 'កន្សែងងូតទឹក កន្សែងជូតមុខ ភួយបន្ថែម', 'placeholder' => 'How many towels needed (e.g. 2 bath towels)', 'sort_order' => 3],
            ['slug' => 'water', 'type' => 'amenities', 'icon' => 'water_bottle', 'title_en' => 'Water & Ice Bucket', 'title_km' => 'ទឹកសុទ្ធ & ធុងទឹកកក', 'desc_en' => 'Bottled water, ice cubes, glasses', 'desc_km' => 'ទឹកសុទ្ធបន្ថែម ធុងទឹកកក កែវស្អាត', 'placeholder' => 'e.g. 2 bottles of water and an ice bucket', 'sort_order' => 4],
            ['slug' => 'toiletries', 'type' => 'amenities', 'icon' => 'sanitizer', 'title_en' => 'Toiletries & Dental Kit', 'title_km' => 'ច្រាសដុសធ្មេញ & សាប៊ូ', 'desc_en' => 'Toothbrush, shampoo, body gel, slippers', 'desc_km' => 'ច្រាសដុសធ្មេញ សាប៊ូកក់សក់ ស្បែកជើងក្នុងបន្ទប់', 'placeholder' => 'e.g. 2 dental kits and extra shower gel', 'sort_order' => 5],
            ['slug' => 'maintenance', 'type' => 'maintenance', 'icon' => 'ac_unit', 'title_en' => 'AC / Tech Support', 'title_km' => 'ជួសជុលម៉ាស៊ីនត្រជាក់/ភ្លើង', 'desc_en' => 'Cooling, lighting, TV or shower issue', 'desc_km' => 'ម៉ាស៊ីនត្រជាក់មិនត្រជាក់ ទូរទស្សន៍ ឬទឹកឈូក', 'placeholder' => 'Describe what needs checking (e.g. AC remote not working)', 'sort_order' => 6],
            ['slug' => 'wakeup', 'type' => 'other', 'icon' => 'alarm', 'title_en' => 'Morning Wake-Up Call', 'title_km' => 'សេវាដាស់ពេលព្រឹក', 'desc_en' => 'Telephone call at scheduled time', 'desc_km' => 'បុគ្គលិកតេដាស់តាមម៉ោងកំណត់', 'placeholder' => 'What time should reception call you? (e.g. 6:30 AM)', 'sort_order' => 7],
            ['slug' => 'late_checkout', 'type' => 'late_checkout', 'icon' => 'update', 'title_en' => 'Late Check-out Inquiry', 'title_km' => 'ស្នើសុំពន្យារពេលចេញ', 'desc_en' => 'Inquire complimentary or paid extension', 'desc_km' => 'សាកសួរការស្នាក់នៅបន្ថែមលើសម៉ោង ១២', 'placeholder' => 'Requested check-out time (e.g. 2:00 PM)', 'sort_order' => 8],
            ['slug' => 'luggage', 'type' => 'other', 'icon' => 'luggage', 'title_en' => 'Luggage / Bellman', 'title_km' => 'ជញ្ជូនវ៉ាលី', 'desc_en' => 'Assistance carrying luggage at checkout', 'desc_km' => 'ជួយលើកវ៉ាលីចុះមក Reception', 'placeholder' => 'When should bellman arrive at your room?', 'sort_order' => 9],
        ];

        foreach ($defaults as $item) {
            self::create($item);
        }
    }
}
