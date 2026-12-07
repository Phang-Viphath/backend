<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_km')->nullable();
            $table->string('icon')->default('restaurant');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pos_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('pos_categories')->nullOnDelete();
            $table->string('name');
            $table->string('name_km')->nullable();
            $table->text('description')->nullable();
            $table->text('description_km')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('image')->nullable();
            $table->string('item_type')->default('dining'); // dining, beverage, minibar, service
            $table->boolean('is_available')->default(true);
            $table->integer('preparation_time_minutes')->default(20);
            $table->timestamps();
        });

        Schema::create('pos_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->unsignedBigInteger('reservation_id')->nullable()->index();
            $table->string('room_number')->index();
            $table->string('guest_name')->nullable();
            $table->string('order_source')->default('in_room_concierge'); // in_room_concierge, front_desk_pos, restaurant
            $table->string('status')->default('pending'); // pending, preparing, delivered, cancelled
            $table->string('payment_status')->default('charged_to_room'); // charged_to_room, paid_cash, paid_khqr
            $table->decimal('subtotal', 10, 2)->default(0.00);
            $table->decimal('tax', 10, 2)->default(0.00);
            $table->decimal('total', 10, 2)->default(0.00);
            $table->text('special_instructions')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->foreign('reservation_id')->references('id')->on('reservations')->nullOnDelete();
        });

        Schema::create('pos_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('pos_orders')->cascadeOnDelete();
            $table->foreignId('pos_item_id')->nullable()->constrained('pos_items')->nullOnDelete();
            $table->string('item_name');
            $table->decimal('price', 10, 2);
            $table->integer('quantity')->default(1);
            $table->decimal('subtotal', 10, 2);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        // Seed initial categories and hotel menu items
        $this->seedInitialMenu();
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_order_items');
        Schema::dropIfExists('pos_orders');
        Schema::dropIfExists('pos_items');
        Schema::dropIfExists('pos_categories');
    }

    private function seedInitialMenu(): void
    {
        $now = now();

        $catMain = DB::table('pos_categories')->insertGetId([
            'name' => 'Main Courses & Local Cuisine',
            'name_km' => 'ម្ហូបចម្បង & ម្ហូបប្រចាំតំបន់',
            'icon' => 'dinner_dining',
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $catBreakfast = DB::table('pos_categories')->insertGetId([
            'name' => 'Breakfast & Bakery',
            'name_km' => 'អាហារពេលព្រឹក & នំប៉័ង',
            'icon' => 'bakery_dining',
            'sort_order' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $catDrinks = DB::table('pos_categories')->insertGetId([
            'name' => 'Beverages, Coffee & Juices',
            'name_km' => 'ភេសជ្ជៈ កាហ្វេ & ទឹកផ្លែឈើ',
            'icon' => 'local_cafe',
            'sort_order' => 3,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $catMinibar = DB::table('pos_categories')->insertGetId([
            'name' => 'In-Room Minibar & Snacks',
            'name_km' => 'មីនីបារ & អាហារសម្រន់ក្នុងបន្ទប់',
            'icon' => 'liquor',
            'sort_order' => 4,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $items = [
            // Mains
            [
                'category_id' => $catMain,
                'name' => 'Battambang Lok Lak Beef with Rice',
                'name_km' => 'បាយឡុកឡាក់សាច់គោបាត់ដំបង',
                'description' => 'Tender stir-fried marinated beef cubes with pepper lime sauce, fresh tomato and steamed jasmine rice.',
                'description_km' => 'សាច់គោផុយឆាជាមួយម្រេចកំពត និងក្រូចឆ្មា ប៉េងប៉ោះស្រស់ និងបាយផ្កាម្លិះក្តៅៗ។',
                'price' => 6.50,
                'item_type' => 'dining',
                'image' => 'https://images.unsplash.com/photo-1544025162-d76694265947?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 25,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catMain,
                'name' => 'Traditional Khmer Fish Amok',
                'name_km' => 'អាម៉ុកត្រីរសជាតិដើមបែបខ្មែរ',
                'description' => 'Steamed river fish fillet in fragrant coconut kroeung curry custard, served in banana leaf cup with rice.',
                'description_km' => 'ត្រីទន្លេស្រស់ចំហុយជាមួយគ្រឿងការីខ្ទិះដូងឈ្ងុយឆ្ងាញ់ ដាក់ក្នុងកន្ទោងស្លឹកចេក។',
                'price' => 6.00,
                'item_type' => 'dining',
                'image' => 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catMain,
                'name' => 'Battambang Hotel Club Sandwich',
                'name_km' => 'ក្លឹបសាំងវិចពិសេសជាមួយដំឡូងបារាំងបំពង',
                'description' => 'Triple-decker toasted sandwich with roasted chicken breast, crispy bacon, fried egg, cheese and golden fries.',
                'description_km' => 'សាំងវិច ៣ ជាន់សាច់ទ្រូងមាន់អាំង បាសុងបំពង ស៊ុតចៀន ឈីស និងដំឡូងបំពងស្រួយ។',
                'price' => 5.50,
                'item_type' => 'dining',
                'image' => 'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],

            // Breakfast
            [
                'category_id' => $catBreakfast,
                'name' => 'Royal American Breakfast Set',
                'name_km' => 'ឈុតអាហារពេលព្រឹកបែបរ៉ូយ៉ាល់',
                'description' => 'Two farm eggs cooked to choice, pork sausages, crispy bacon, grilled tomato, hash brown, butter toast and jam.',
                'description_km' => 'ស៊ុត ២ គ្រាប់តាមចំណូលចិត្ត ប្រហិតសាច់ជ្រូក បាសុងស្រួយ ប៉េងប៉ោះអាំង នំប៉័ងប៊័រ និងដំណាប់។',
                'price' => 5.00,
                'item_type' => 'dining',
                'image' => 'https://images.unsplash.com/photo-1533089860892-a7c6f0a88666?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 15,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catBreakfast,
                'name' => 'Pork Rice (Bai Sach Chrouk)',
                'name_km' => 'បាយសាច់ជ្រូកអាំងពិសេស',
                'description' => 'Marinated sliced grilled pork served over broken rice, accompanied by pickled cucumbers, radish and clear broth.',
                'description_km' => 'សាច់ជ្រូកបន្ទះអាំងឈ្ងុយ លើបាយក្តៅៗ ជាមួយជ្រក់ត្រសក់ ការ៉ុត និងស៊ុបក្តៅ។',
                'price' => 3.50,
                'item_type' => 'dining',
                'image' => 'https://images.unsplash.com/photo-1541832676-9b763b0239ab?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 15,
                'created_at' => $now,
                'updated_at' => $now,
            ],

            // Drinks
            [
                'category_id' => $catDrinks,
                'name' => 'Iced Condensed Milk Coffee (Cafe Teuk Doh Koh)',
                'name_km' => 'កាហ្វេទឹកដោះគោទឹកកក',
                'description' => 'Authentic Cambodian robust dark roast coffee dripped over rich sweetened condensed milk and crushed ice.',
                'description_km' => 'កាហ្វេខ្មៅឈ្ងុយឆ្ងាញ់លាយទឹកដោះគោខាប់ និងទឹកកកឈ្ងុយផ្អែមត្រជាក់ចិត្ត។',
                'price' => 2.50,
                'item_type' => 'beverage',
                'image' => 'https://images.unsplash.com/photo-1517701550927-30cf4ba1dba5?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 8,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catDrinks,
                'name' => 'Fresh Young Coconut Juice',
                'name_km' => 'ទឹកដូងក្រអូបស្រស់',
                'description' => 'Whole fresh local young sweet coconut served chilled with a spoon for meat.',
                'description_km' => 'ដូងខ្ចីក្រអូបធម្មជាតិស្រស់ ត្រជាក់ចិត្ត ផ្អែមឈ្ងុយពីចម្ការ។',
                'price' => 2.00,
                'item_type' => 'beverage',
                'image' => 'https://images.unsplash.com/photo-1525385133512-2f3bdd039054?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ],

            // Minibar
            [
                'category_id' => $catMinibar,
                'name' => 'Angkor Premium Beer Can 330ml',
                'name_km' => 'ស្រាបៀរអង្គរ កំប៉ុង ៣៣០មល',
                'description' => 'Chilled local national premium lager beer.',
                'description_km' => 'ស្រាបៀរអង្គរត្រជាក់ កំប៉ុង ៣៣០មល ក្នុងមីនីបារ។',
                'price' => 2.00,
                'item_type' => 'minibar',
                'image' => 'https://images.unsplash.com/photo-1608270119864-706509b552c6?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catMinibar,
                'name' => 'Coca-Cola Original Can 330ml',
                'name_km' => 'កូកាកូឡា កំប៉ុង ៣៣០មល',
                'description' => 'Classic Coca-Cola chilled can.',
                'description_km' => 'កូកាកូឡាត្រជាក់ស្រិប។',
                'price' => 1.50,
                'item_type' => 'minibar',
                'image' => 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category_id' => $catMinibar,
                'name' => 'Pringles Potato Chips (Original 107g)',
                'name_km' => 'ដំឡូងបំពង ព្រីងហ្គល (Pringles)',
                'description' => 'Crispy original flavor potato chips in cylindrical container.',
                'description_km' => 'ដំឡូងបារាំងបំពងកំប៉ុងមូលស្រួយឆ្ងាញ់។',
                'price' => 2.50,
                'item_type' => 'minibar',
                'image' => 'https://images.unsplash.com/photo-1566478989037-eec170784d0b?w=600&auto=format&fit=crop&q=80',
                'is_available' => true,
                'preparation_time_minutes' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('pos_items')->insert($items);
    }
};
