<?php

namespace App\Console\Commands;

use App\Enums\BehaviorEventType;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SeedRealisticStore extends Command
{
    protected $signature = 'app:seed-realistic-store
        {--products=1000 : Number of products to create}
        {--customers=50 : Number of test customers to create}
        {--behaviors=8000 : Number of behavior records to generate}
        {--orders=0 : Turn recorded purchase behaviours into real orders (0 = skip)}
        {--fresh : Delete existing seed data before creating new}
        {--lean : Skip product_attribute_values / inventories / price_indices / channels (faster, but products will not be visible in storefront — sufficient for recommender training)}
        {--quiet-bench : Suppress progress bars (for benchmark runs)}';

    protected $description = 'Seed store with realistic products, customers, and behavior data for AI recommendations training';

    /**
     * Realistic category tree: parent => [children]
     */
    private array $categoryTree = [
        'Electronics' => [
            'Smartphones & Accessories',
            'Laptops & Computers',
            'Audio & Headphones',
            'Cameras & Photography',
            'Smart Home Devices',
        ],
        'Clothing' => [
            'Men\'s Fashion',
            'Women\'s Fashion',
            'Kids\' Clothing',
            'Shoes & Footwear',
            'Accessories & Jewelry',
        ],
        'Home & Kitchen' => [
            'Furniture',
            'Kitchen Appliances',
            'Bedding & Bath',
            'Home Decor',
            'Lighting',
        ],
        'Sports & Outdoors' => [
            'Fitness Equipment',
            'Outdoor Recreation',
            'Sports Clothing',
            'Cycling',
        ],
        'Books & Media' => [
            'Fiction',
            'Non-Fiction',
            'Educational',
            'Comics & Graphic Novels',
        ],
        'Beauty & Health' => [
            'Skincare',
            'Haircare',
            'Makeup',
            'Vitamins & Supplements',
        ],
    ];

    /**
     * Product templates per leaf category: [name_template, price_min, price_max, weight_min, weight_max]
     */
    private array $productTemplates = [
        'Smartphones & Accessories' => [
            ['Samsung Galaxy S24 Ultra 256GB', 899, 1299, 0.23, 0.25],
            ['iPhone 15 Pro Max 512GB', 1099, 1499, 0.22, 0.24],
            ['Google Pixel 8 Pro', 699, 999, 0.21, 0.23],
            ['OnePlus 12 16GB RAM', 599, 899, 0.22, 0.24],
            ['Xiaomi 14 Ultra', 499, 799, 0.22, 0.24],
            ['USB-C Fast Charger 65W', 19, 49, 0.1, 0.15],
            ['Wireless Charging Pad 15W', 15, 39, 0.12, 0.18],
            ['Tempered Glass Screen Protector', 5, 19, 0.02, 0.05],
            ['Phone Case Leather Premium', 15, 45, 0.05, 0.08],
            ['Car Phone Mount Magnetic', 12, 35, 0.08, 0.12],
            ['Power Bank 20000mAh', 25, 69, 0.35, 0.45],
            ['Bluetooth Earpiece Mono', 15, 39, 0.02, 0.04],
            ['Phone Grip Ring Holder', 5, 15, 0.02, 0.03],
            ['MicroSD Card 256GB', 19, 49, 0.01, 0.02],
            ['Selfie Stick Tripod Combo', 12, 35, 0.15, 0.25],
        ],
        'Laptops & Computers' => [
            ['MacBook Pro 14" M3 Pro', 1599, 2499, 1.55, 1.63],
            ['Dell XPS 15 Intel i9', 1299, 1999, 1.86, 1.92],
            ['Lenovo ThinkPad X1 Carbon', 1199, 1899, 1.12, 1.24],
            ['ASUS ROG Strix G16 Gaming', 1299, 1999, 2.3, 2.5],
            ['HP Spectre x360 16"', 1099, 1799, 1.95, 2.05],
            ['Mechanical Keyboard RGB', 59, 159, 0.8, 1.2],
            ['Wireless Mouse Ergonomic', 29, 89, 0.08, 0.12],
            ['Laptop Stand Aluminum', 25, 69, 0.5, 0.8],
            ['USB-C Docking Station', 49, 149, 0.25, 0.4],
            ['Laptop Sleeve 15.6"', 15, 45, 0.2, 0.35],
            ['External SSD 1TB NVMe', 69, 149, 0.05, 0.08],
            ['Monitor 27" 4K IPS', 299, 599, 5.0, 7.0],
            ['Webcam 4K Autofocus', 49, 129, 0.1, 0.15],
            ['RAM DDR5 32GB Kit', 89, 179, 0.05, 0.08],
            ['Cooling Pad Laptop', 19, 49, 0.6, 0.9],
        ],
        'Audio & Headphones' => [
            ['Sony WH-1000XM5 ANC', 279, 399, 0.25, 0.27],
            ['AirPods Pro 2nd Gen', 199, 249, 0.05, 0.06],
            ['Bose QuietComfort Ultra', 299, 429, 0.25, 0.28],
            ['JBL Charge 5 Speaker', 129, 179, 0.96, 0.98],
            ['Sennheiser HD 660S2', 399, 549, 0.26, 0.30],
            ['Wireless Earbuds Sport', 29, 79, 0.04, 0.06],
            ['Studio Monitor Speakers Pair', 199, 499, 5.0, 8.0],
            ['Vinyl Record Player', 99, 299, 3.5, 5.0],
            ['DAC USB Headphone Amp', 49, 199, 0.15, 0.25],
            ['In-Ear Monitors IEM', 79, 299, 0.03, 0.05],
            ['Microphone Condenser USB', 49, 149, 0.35, 0.55],
            ['Soundbar 2.1 Dolby Atmos', 199, 499, 3.0, 5.0],
        ],
        'Cameras & Photography' => [
            ['Canon EOS R6 Mark II Body', 1999, 2499, 0.67, 0.70],
            ['Sony Alpha A7 IV', 1799, 2499, 0.66, 0.69],
            ['Nikon Z8 Mirrorless', 2999, 3999, 0.91, 0.95],
            ['GoPro Hero 12 Black', 299, 399, 0.15, 0.17],
            ['DJI Mini 4 Pro Drone', 699, 999, 0.25, 0.30],
            ['Camera Tripod Carbon Fiber', 89, 249, 1.2, 1.8],
            ['SD Card 128GB V90', 39, 89, 0.01, 0.02],
            ['Camera Bag Backpack', 49, 149, 1.0, 1.5],
            ['Lens Filter Set UV/CPL/ND', 29, 79, 0.1, 0.15],
            ['Ring Light 18" LED', 39, 99, 1.5, 2.0],
            ['Photo Printer Portable', 99, 199, 0.7, 0.9],
        ],
        'Smart Home Devices' => [
            ['Amazon Echo Dot 5th Gen', 29, 49, 0.30, 0.34],
            ['Google Nest Hub Max', 179, 229, 1.32, 1.36],
            ['Philips Hue Starter Kit', 129, 199, 0.5, 0.7],
            ['Ring Video Doorbell Pro 2', 179, 249, 0.26, 0.30],
            ['Roomba j7+ Robot Vacuum', 499, 799, 3.4, 3.6],
            ['Smart Thermostat WiFi', 99, 249, 0.2, 0.3],
            ['Security Camera Indoor Pan', 29, 79, 0.15, 0.25],
            ['Smart Lock Keypad Deadbolt', 149, 299, 0.8, 1.2],
            ['WiFi Smart Plug 4-Pack', 19, 39, 0.15, 0.25],
            ['Air Quality Monitor', 69, 149, 0.15, 0.25],
        ],
        'Men\'s Fashion' => [
            ['Slim Fit Oxford Shirt', 29, 69, 0.25, 0.35],
            ['Classic Chino Pants', 35, 79, 0.4, 0.5],
            ['Wool Blend Blazer', 89, 249, 0.7, 0.9],
            ['Denim Jacket Vintage Wash', 49, 129, 0.6, 0.8],
            ['Merino Wool Sweater V-Neck', 45, 99, 0.3, 0.4],
            ['Leather Belt Italian', 25, 69, 0.15, 0.25],
            ['Casual Polo Shirt', 25, 59, 0.2, 0.3],
            ['Jogger Pants Tapered', 29, 69, 0.35, 0.45],
            ['Down Puffer Jacket', 79, 199, 0.5, 0.7],
            ['Linen Summer Shirt', 35, 79, 0.2, 0.3],
            ['Graphic Tee Cotton', 15, 39, 0.18, 0.25],
            ['Swim Trunks Quick Dry', 19, 49, 0.15, 0.2],
        ],
        'Women\'s Fashion' => [
            ['Cashmere Pullover Sweater', 79, 199, 0.3, 0.4],
            ['High-Waist Skinny Jeans', 39, 89, 0.5, 0.6],
            ['Floral Maxi Dress', 45, 119, 0.3, 0.4],
            ['Leather Crossbody Bag', 49, 149, 0.4, 0.6],
            ['Silk Blouse Elegant', 55, 129, 0.15, 0.25],
            ['Yoga Leggings High Rise', 29, 69, 0.2, 0.3],
            ['Trench Coat Classic', 89, 249, 0.8, 1.1],
            ['Wrap Midi Skirt', 35, 79, 0.25, 0.35],
            ['Cotton Pajama Set', 25, 59, 0.3, 0.4],
            ['Oversized Hoodie', 35, 79, 0.4, 0.5],
            ['Knit Cardigan Long', 45, 99, 0.35, 0.45],
            ['Denim Shorts High-Waist', 25, 59, 0.25, 0.3],
        ],
        'Kids\' Clothing' => [
            ['Dinosaur Print T-Shirt', 9, 19, 0.1, 0.15],
            ['Kids Raincoat Waterproof', 19, 39, 0.25, 0.35],
            ['Cotton Romper Baby', 12, 25, 0.1, 0.15],
            ['School Uniform Polo', 9, 19, 0.15, 0.2],
            ['Princess Tutu Dress', 15, 35, 0.15, 0.25],
            ['Boys Cargo Shorts', 12, 25, 0.15, 0.2],
            ['Toddler Sneakers Velcro', 19, 39, 0.15, 0.25],
            ['Winter Onesie Fleece', 15, 35, 0.2, 0.3],
            ['Superhero Pajama Set', 12, 25, 0.15, 0.2],
            ['Denim Overalls Kids', 19, 39, 0.2, 0.3],
        ],
        'Shoes & Footwear' => [
            ['Nike Air Max 90 Retro', 99, 149, 0.35, 0.45],
            ['Adidas Ultraboost 23', 129, 189, 0.33, 0.40],
            ['Chelsea Boots Leather', 89, 199, 0.6, 0.8],
            ['Running Shoes Lightweight', 69, 129, 0.25, 0.35],
            ['Converse Chuck Taylor High', 49, 79, 0.35, 0.45],
            ['Sandals Birkenstock Arizona', 79, 129, 0.3, 0.4],
            ['Hiking Boots Waterproof', 89, 179, 0.65, 0.85],
            ['Loafers Suede Classic', 59, 129, 0.3, 0.4],
            ['Sneakers Platform White', 49, 99, 0.35, 0.45],
            ['Slippers Memory Foam', 19, 39, 0.2, 0.3],
            ['Dress Shoes Oxford Black', 69, 159, 0.4, 0.5],
            ['Flip Flops Premium', 15, 35, 0.15, 0.2],
        ],
        'Accessories & Jewelry' => [
            ['Watch Automatic Stainless', 149, 499, 0.12, 0.18],
            ['Sunglasses Polarized UV400', 29, 89, 0.03, 0.05],
            ['Silver Chain Necklace 20"', 29, 79, 0.02, 0.04],
            ['Leather Wallet RFID Block', 25, 69, 0.08, 0.12],
            ['Scarf Cashmere Winter', 39, 99, 0.12, 0.18],
            ['Baseball Cap Embroidered', 15, 35, 0.08, 0.12],
            ['Bracelet Sterling Silver', 25, 79, 0.02, 0.04],
            ['Tie Silk Patterned', 19, 49, 0.05, 0.08],
            ['Earrings Gold Hoop Set', 19, 59, 0.01, 0.03],
            ['Backpack Daypack Urban', 39, 99, 0.5, 0.7],
        ],
        'Furniture' => [
            ['Ergonomic Office Chair', 199, 599, 15, 20],
            ['Standing Desk Electric', 349, 799, 25, 35],
            ['Sofa 3-Seater Modern', 499, 1299, 35, 50],
            ['Coffee Table Walnut', 149, 399, 12, 18],
            ['Bookshelf 5-Tier Oak', 99, 249, 15, 22],
            ['Dining Table 6-Seater', 299, 799, 25, 40],
            ['Bed Frame Queen Platform', 249, 599, 20, 30],
            ['TV Stand Media Console', 149, 399, 15, 25],
            ['Nightstand Bedside 2-Drawer', 69, 179, 8, 12],
            ['Accent Chair Velvet', 199, 499, 10, 15],
        ],
        'Kitchen Appliances' => [
            ['Air Fryer 5.8 Qt Digital', 69, 149, 4.5, 5.5],
            ['Espresso Machine Automatic', 199, 599, 5, 8],
            ['Stand Mixer 600W', 149, 349, 6, 9],
            ['Blender High-Speed 1500W', 49, 149, 2.5, 3.5],
            ['Instant Pot 8 Qt', 69, 129, 5, 7],
            ['Toaster Oven Convection', 49, 129, 4, 6],
            ['Food Processor 12-Cup', 79, 199, 4, 6],
            ['Electric Kettle Glass 1.7L', 25, 59, 0.8, 1.2],
            ['Knife Set 15-Piece Block', 49, 149, 3, 5],
            ['Cast Iron Skillet 12"', 25, 59, 3.5, 4.0],
            ['Rice Cooker 10-Cup', 29, 69, 2.5, 3.5],
        ],
        'Bedding & Bath' => [
            ['Egyptian Cotton Sheet Set Queen', 59, 149, 1.5, 2.0],
            ['Memory Foam Pillow Cooling', 29, 79, 1.0, 1.5],
            ['Weighted Blanket 15 lbs', 39, 89, 6.5, 7.0],
            ['Duvet Insert Down Alternative', 49, 129, 2.0, 3.0],
            ['Turkish Bath Towel Set 6pc', 35, 89, 2.0, 3.0],
            ['Bamboo Bath Mat', 19, 49, 0.5, 0.8],
            ['Shower Curtain Fabric', 15, 39, 0.3, 0.5],
            ['Mattress Topper Gel Foam', 79, 199, 5, 8],
            ['Throw Blanket Fleece', 19, 49, 0.5, 0.8],
            ['Pillow Protector Set', 12, 29, 0.2, 0.3],
        ],
        'Home Decor' => [
            ['Canvas Wall Art Abstract', 29, 99, 0.5, 1.0],
            ['Table Lamp Modern Ceramic', 35, 89, 1.0, 1.5],
            ['Indoor Plant Pot Set', 19, 49, 0.5, 1.0],
            ['Decorative Throw Pillow Set', 25, 69, 0.5, 0.8],
            ['Wall Clock Minimalist', 19, 49, 0.4, 0.6],
            ['Scented Candle Set 3-Pack', 19, 49, 0.8, 1.2],
            ['Picture Frame Collage', 15, 39, 0.5, 0.8],
            ['Vase Ceramic Modern', 19, 59, 0.5, 1.0],
            ['Mirror Round 24"', 39, 99, 2.0, 3.0],
            ['Area Rug 5x7 Geometric', 59, 179, 3.0, 5.0],
        ],
        'Lighting' => [
            ['LED Desk Lamp Dimmable', 25, 69, 0.5, 0.8],
            ['Floor Lamp Arc Modern', 79, 199, 4, 6],
            ['String Lights Outdoor 48ft', 19, 49, 0.5, 0.8],
            ['Pendant Light Industrial', 39, 119, 1.5, 2.5],
            ['Smart LED Bulb 4-Pack', 19, 49, 0.3, 0.5],
            ['Chandelier Crystal 6-Light', 149, 399, 5, 8],
            ['Night Light Plug-In LED', 9, 19, 0.05, 0.1],
            ['Motion Sensor Light Solar', 15, 39, 0.2, 0.3],
            ['Under Cabinet LED Strip', 15, 39, 0.15, 0.25],
            ['Table Lamp Touch Control', 25, 59, 0.8, 1.2],
        ],
        'Fitness Equipment' => [
            ['Adjustable Dumbbell Set 50lb', 149, 349, 22, 25],
            ['Yoga Mat Premium 6mm', 19, 49, 1.0, 1.5],
            ['Resistance Bands Set 5pc', 12, 29, 0.3, 0.5],
            ['Treadmill Folding Compact', 399, 899, 30, 45],
            ['Kettlebell Cast Iron 35lb', 29, 69, 15, 16],
            ['Pull-Up Bar Doorway', 19, 49, 2, 3],
            ['Jump Rope Speed Weighted', 9, 25, 0.2, 0.3],
            ['Foam Roller 18"', 15, 35, 0.5, 0.8],
            ['Fitness Tracker Band', 29, 99, 0.03, 0.05],
            ['Gym Bag Duffel', 25, 69, 0.5, 0.8],
        ],
        'Outdoor Recreation' => [
            ['Tent 4-Person Waterproof', 99, 249, 3, 5],
            ['Sleeping Bag 20F Mummy', 49, 129, 1.5, 2.5],
            ['Camping Stove Portable', 29, 79, 0.4, 0.6],
            ['Hiking Backpack 50L', 69, 179, 1.2, 1.8],
            ['Hammock Nylon with Straps', 25, 59, 0.5, 0.7],
            ['Headlamp Rechargeable 1000lm', 15, 39, 0.08, 0.12],
            ['Water Bottle Insulated 32oz', 19, 39, 0.3, 0.4],
            ['Camping Chair Foldable', 25, 69, 2.5, 3.5],
            ['Binoculars 10x42 Waterproof', 79, 199, 0.6, 0.8],
            ['Cooler Portable 30-Can', 29, 79, 2, 3],
        ],
        'Sports Clothing' => [
            ['Running Shorts Quick Dry', 19, 49, 0.1, 0.15],
            ['Compression Tights Men', 25, 59, 0.15, 0.25],
            ['Sports Bra High Impact', 19, 49, 0.1, 0.15],
            ['Moisture Wicking T-Shirt', 15, 35, 0.15, 0.2],
            ['Windbreaker Jacket Light', 35, 89, 0.25, 0.35],
            ['Thermal Base Layer Set', 29, 69, 0.3, 0.4],
            ['Gym Gloves Padded', 12, 29, 0.08, 0.12],
            ['Compression Socks 3-Pack', 15, 35, 0.1, 0.15],
            ['Training Hoodie Zip-Up', 35, 79, 0.4, 0.5],
            ['Cap Running Reflective', 12, 29, 0.06, 0.08],
        ],
        'Cycling' => [
            ['Mountain Bike 29" Aluminum', 499, 1299, 12, 15],
            ['Bike Helmet MIPS Safety', 49, 149, 0.3, 0.4],
            ['Cycling Shorts Padded', 25, 69, 0.15, 0.25],
            ['Bike Lock U-Lock Heavy', 25, 59, 0.8, 1.2],
            ['Cycling Gloves Full Finger', 15, 39, 0.08, 0.12],
            ['Bike Light Set Front+Rear', 15, 39, 0.1, 0.15],
            ['Water Bottle Cage Aluminum', 9, 19, 0.04, 0.06],
            ['Bike Pump Floor Standing', 19, 49, 0.8, 1.2],
            ['Cycling Jersey Short Sleeve', 29, 79, 0.15, 0.2],
            ['Bike Phone Mount Universal', 12, 29, 0.06, 0.1],
        ],
        'Fiction' => [
            ['The Last Horizon Novel', 9, 19, 0.3, 0.5],
            ['Mystery at Midnight Paperback', 8, 16, 0.25, 0.4],
            ['Sci-Fi Anthology Collection', 12, 25, 0.4, 0.6],
            ['Romance Bestseller 2024', 9, 18, 0.3, 0.45],
            ['Thriller Dark Waters', 10, 20, 0.3, 0.45],
            ['Historical Fiction Empire', 11, 22, 0.35, 0.5],
            ['Fantasy Epic Dragon Crown', 12, 24, 0.4, 0.6],
            ['Crime Detective Novel', 9, 18, 0.3, 0.45],
            ['Literary Fiction Voices', 10, 20, 0.3, 0.45],
            ['Short Stories Collection', 8, 16, 0.25, 0.35],
        ],
        'Non-Fiction' => [
            ['Atomic Habits Bestseller', 12, 22, 0.35, 0.45],
            ['History of Tomorrow', 14, 28, 0.4, 0.55],
            ['Psychology of Money', 11, 20, 0.3, 0.4],
            ['Sapiens Illustrated Edition', 19, 35, 0.6, 0.8],
            ['Memoir Finding Myself', 10, 20, 0.3, 0.4],
            ['Biography Tech Titan', 12, 24, 0.35, 0.5],
            ['Science of Everything', 14, 28, 0.4, 0.55],
            ['Travel Journal World', 11, 22, 0.3, 0.45],
            ['Cooking Mediterranean Guide', 15, 30, 0.5, 0.7],
            ['Philosophy Modern Mind', 12, 24, 0.35, 0.5],
        ],
        'Educational' => [
            ['Python Programming Guide', 29, 59, 0.5, 0.7],
            ['Mathematics Fundamentals', 25, 49, 0.6, 0.8],
            ['English Grammar Workbook', 12, 25, 0.4, 0.55],
            ['SAT Prep Complete 2024', 19, 39, 0.7, 0.9],
            ['Data Science Handbook', 35, 69, 0.5, 0.7],
            ['Machine Learning Intro', 39, 79, 0.5, 0.7],
            ['Web Development Bootcamp', 29, 59, 0.5, 0.65],
            ['Business Strategy MBA', 25, 49, 0.45, 0.6],
            ['Language Learning Spanish', 15, 29, 0.35, 0.5],
            ['Art History Complete', 22, 45, 0.8, 1.2],
        ],
        'Comics & Graphic Novels' => [
            ['Manga Volume 1 Hero', 8, 14, 0.2, 0.3],
            ['Batman Year One Deluxe', 12, 25, 0.35, 0.5],
            ['Indie Comic Anthology', 10, 20, 0.3, 0.4],
            ['Graphic Novel Persepolis', 12, 22, 0.35, 0.5],
            ['Marvel Omnibus Collection', 49, 99, 1.5, 2.5],
            ['Webtoon Print Edition', 10, 18, 0.25, 0.35],
            ['Comic Art Tutorial Book', 15, 29, 0.4, 0.55],
            ['Sci-Fi Graphic Novel', 14, 25, 0.35, 0.5],
        ],
        'Skincare' => [
            ['Moisturizer SPF 30 Daily', 15, 39, 0.1, 0.15],
            ['Vitamin C Serum 30ml', 19, 49, 0.05, 0.08],
            ['Cleanser Gentle Foam', 9, 25, 0.15, 0.2],
            ['Retinol Night Cream', 25, 59, 0.05, 0.08],
            ['Sunscreen Mineral SPF 50', 12, 29, 0.1, 0.15],
            ['Eye Cream Anti-Aging', 19, 49, 0.02, 0.04],
            ['Face Mask Sheet 10-Pack', 9, 25, 0.15, 0.2],
            ['Toner Hydrating Rose', 12, 29, 0.2, 0.25],
            ['Exfoliator Scrub Gentle', 12, 29, 0.1, 0.15],
            ['Face Oil Argan Organic', 15, 39, 0.05, 0.08],
        ],
        'Haircare' => [
            ['Shampoo Sulfate-Free 500ml', 12, 29, 0.5, 0.55],
            ['Conditioner Deep Repair', 12, 29, 0.5, 0.55],
            ['Hair Dryer Ionic 1875W', 29, 79, 0.6, 0.8],
            ['Flat Iron Ceramic 1"', 25, 69, 0.3, 0.5],
            ['Hair Oil Argan Treatment', 12, 29, 0.1, 0.15],
            ['Hair Mask Keratin 250ml', 15, 35, 0.3, 0.35],
            ['Dry Shampoo Spray', 8, 19, 0.15, 0.2],
            ['Hair Brush Detangling', 9, 25, 0.1, 0.15],
            ['Curling Wand 25mm', 25, 59, 0.3, 0.5],
            ['Leave-In Conditioner Spray', 10, 25, 0.2, 0.25],
        ],
        'Makeup' => [
            ['Foundation Liquid Full Cover', 19, 49, 0.05, 0.08],
            ['Mascara Volumizing Black', 9, 25, 0.02, 0.03],
            ['Lipstick Matte Long-Wear', 12, 29, 0.02, 0.04],
            ['Eyeshadow Palette 12 Colors', 15, 39, 0.1, 0.15],
            ['Concealer Stick Medium', 9, 22, 0.02, 0.03],
            ['Setting Spray Mist', 9, 19, 0.1, 0.15],
            ['Makeup Brush Set 12pc', 15, 39, 0.15, 0.25],
            ['Blush Powder Compact', 10, 25, 0.05, 0.08],
            ['Primer Pore Minimizing', 12, 29, 0.05, 0.08],
            ['Brow Pencil Waterproof', 8, 18, 0.01, 0.02],
        ],
        'Vitamins & Supplements' => [
            ['Multivitamin Daily 90ct', 12, 29, 0.15, 0.2],
            ['Omega-3 Fish Oil 120ct', 15, 35, 0.2, 0.3],
            ['Vitamin D3 5000IU 120ct', 9, 19, 0.08, 0.12],
            ['Protein Powder Whey 2lb', 25, 59, 0.9, 1.0],
            ['Probiotic 50 Billion CFU', 19, 39, 0.08, 0.12],
            ['Collagen Peptides Powder', 19, 45, 0.3, 0.4],
            ['Magnesium Glycinate 120ct', 12, 25, 0.1, 0.15],
            ['Ashwagandha Extract 60ct', 12, 25, 0.06, 0.1],
            ['Creatine Monohydrate 500g', 15, 35, 0.5, 0.55],
            ['BCAA Powder Fruit Punch', 15, 29, 0.35, 0.4],
        ],
    ];

    /**
     * User persona types — each has preferred categories for realistic behavior.
     */
    private array $personas = [
        'tech_enthusiast' => [
            'categories' => ['Smartphones & Accessories', 'Laptops & Computers', 'Audio & Headphones', 'Cameras & Photography', 'Smart Home Devices'],
            'weight' => 20,
        ],
        'fashionista' => [
            'categories' => ['Women\'s Fashion', 'Men\'s Fashion', 'Shoes & Footwear', 'Accessories & Jewelry', 'Makeup'],
            'weight' => 15,
        ],
        'fitness_buff' => [
            'categories' => ['Fitness Equipment', 'Sports Clothing', 'Vitamins & Supplements', 'Outdoor Recreation', 'Cycling'],
            'weight' => 15,
        ],
        'bookworm' => [
            'categories' => ['Fiction', 'Non-Fiction', 'Educational', 'Comics & Graphic Novels'],
            'weight' => 10,
        ],
        'homemaker' => [
            'categories' => ['Furniture', 'Kitchen Appliances', 'Bedding & Bath', 'Home Decor', 'Lighting'],
            'weight' => 15,
        ],
        'parent' => [
            'categories' => ['Kids\' Clothing', 'Educational', 'Home Decor', 'Kitchen Appliances', 'Bedding & Bath'],
            'weight' => 10,
        ],
        'beauty_lover' => [
            'categories' => ['Skincare', 'Haircare', 'Makeup', 'Vitamins & Supplements', 'Accessories & Jewelry'],
            'weight' => 10,
        ],
        'explorer' => [
            'categories' => ['Outdoor Recreation', 'Cycling', 'Cameras & Photography', 'Sports Clothing', 'Fitness Equipment'],
            'weight' => 5,
        ],
    ];

    private array $attributeTypeFields = [
        'text'        => 'text_value',
        'textarea'    => 'text_value',
        'price'       => 'float_value',
        'boolean'     => 'boolean_value',
        'select'      => 'integer_value',
        'multiselect' => 'text_value',
        'datetime'    => 'datetime_value',
        'date'        => 'date_value',
        'file'        => 'text_value',
        'image'       => 'text_value',
        'checkbox'    => 'text_value',
    ];

    private bool $lean = false;
    private bool $quietBench = false;

    public function handle(): int
    {
        $productCount = (int) $this->option('products');
        $customerCount = (int) $this->option('customers');
        $behaviorCount = (int) $this->option('behaviors');
        $this->lean = (bool) $this->option('lean');
        $this->quietBench = (bool) $this->option('quiet-bench');

        $this->info("=== Seeding Realistic Store ===");
        $this->info("Products: {$productCount} | Customers: {$customerCount} | Behaviors: {$behaviorCount}"
            . ($this->lean ? ' | lean=on' : '')
            . ($this->quietBench ? ' | quiet=on' : ''));
        $this->newLine();

        if ($this->option('fresh')) {
            $this->warn('Clearing existing seed data...');
            $this->clearData();
        }

        // Step 1: Categories
        $this->info('[1/4] Creating categories...');
        $categoryMap = $this->createCategories();
        $this->info('  Created ' . count($categoryMap) . ' categories');

        // Step 2: Products
        $this->info('[2/4] Creating products...');
        $productMap = $this->createProducts($productCount, $categoryMap);
        $this->info('  Created ' . count($productMap) . ' products');

        // Step 3: Customers
        $this->info('[3/4] Creating customers...');
        $customers = $this->createCustomers($customerCount);
        $this->info('  Created ' . count($customers) . ' customers');

        // Step 4: Behaviors
        $this->info('[4/4] Generating behavior data...');
        $behaviorStats = $this->createBehaviors($behaviorCount, $customers, $productMap, $categoryMap);
        $this->info("  Created {$behaviorStats['total']} behaviors:");
        foreach ($behaviorStats['by_type'] as $type => $count) {
            $this->info("    {$type}: {$count}");
        }

        // Step 5: Orders, derived from the purchase behaviours just written, so
        // the two sources tell the same story instead of contradicting each other.
        $orderCount = (int) $this->option('orders');
        $ordersCreated = 0;
        if ($orderCount > 0) {
            $this->info('[5/5] Creating orders from purchase behaviours...');
            $ordersCreated = $this->createOrders($orderCount);
            $this->info("  Created {$ordersCreated} orders");
        }

        $this->newLine();
        $this->info('=== Done! ===');
        $this->newLine();
        $this->table(['Metric', 'Value'], [
            ['Categories', count($categoryMap)],
            ['Products', count($productMap)],
            ['Customers', count($customers)],
            ['Behaviors', $behaviorStats['total']],
            ['Orders', $ordersCreated],
        ]);

        $this->newLine();
        $this->info('Next steps:');
        $this->line('  1. Train the model:  curl -X POST http://localhost:8001/train');
        $this->line('  2. Check health:     curl http://localhost:8001/health');
        $this->line('  3. Test customer credentials: test1@example.com / password');
        $this->line('     (all test customers use password "password")');
        $this->line('  4. Get a Sanctum token:');
        $this->line('     curl -X POST http://localhost:8000/api/v1/auth/token \\');
        $this->line('       -H "Content-Type: application/json" \\');
        $this->line('       -d \'{"email":"test1@example.com","password":"password"}\'');
        $this->line('  5. Get recommendations:');
        $this->line('     curl http://localhost:8000/api/v1/recommendations \\');
        $this->line('       -H "Authorization: Bearer {token}"');

        return self::SUCCESS;
    }

    private function clearData(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        // Only clear our seeded data, not the root category or Bagisto demo products
        DB::table('user_behaviors')->truncate();

        // Orders we created, identified by the same test customer emails.
        $seedOrderIds = DB::table('orders')->where('customer_email', 'like', 'test%@example.com')->pluck('id');
        if ($seedOrderIds->isNotEmpty()) {
            DB::table('order_items')->whereIn('order_id', $seedOrderIds)->delete();
            DB::table('addresses')->whereIn('order_id', $seedOrderIds)->delete();
            DB::table('order_payment')->whereIn('order_id', $seedOrderIds)->delete();
            DB::table('orders')->whereIn('id', $seedOrderIds)->delete();
        }

        // Delete customers we created (email pattern test*@example.com)
        DB::table('customers')->where('email', 'like', 'test%@example.com')->delete();

        // Delete products we created (SKU pattern SEED-*)
        $seedProductIds = DB::table('products')->where('sku', 'like', 'SEED-%')->pluck('id');
        if ($seedProductIds->isNotEmpty()) {
            DB::table('product_flat')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_attribute_values')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_channels')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_inventories')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_inventory_indices')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_price_indices')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('product_categories')->whereIn('product_id', $seedProductIds)->delete();
            DB::table('products')->whereIn('id', $seedProductIds)->delete();
        }

        // Delete seeded categories (but keep root category id=1)
        $seedCatIds = DB::table('categories')->where('id', '>', 1)
            ->whereIn('id', function ($q) {
                $q->select('category_id')
                    ->from('category_translations')
                    ->where('slug', 'like', 'seed-%');
            })->pluck('id');

        if ($seedCatIds->isNotEmpty()) {
            DB::table('category_translations')->whereIn('category_id', $seedCatIds)->delete();
            DB::table('product_categories')->whereIn('category_id', $seedCatIds)->delete();
            DB::table('categories')->whereIn('id', $seedCatIds)->delete();
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /**
     * Create category tree. Returns [category_name => category_id].
     */
    private function createCategories(): array
    {
        $now = Carbon::now();
        $categoryMap = [];
        $position = 1;

        // Root category should already exist (id=1)
        $rootId = DB::table('categories')->where('parent_id', null)->value('id');
        if (! $rootId) {
            $this->error('Root category not found. Run Bagisto installer first.');
            return [];
        }

        foreach ($this->categoryTree as $parentName => $children) {
            // Create parent category
            $parentSlug = 'seed-' . Str::slug($parentName);

            // Skip if already exists
            $existingParent = DB::table('category_translations')
                ->where('slug', $parentSlug)
                ->where('locale', 'en')
                ->value('category_id');

            if ($existingParent) {
                $parentId = $existingParent;
            } else {
                $parentId = DB::table('categories')->insertGetId([
                    'position'   => $position++,
                    'status'     => 1,
                    'display_mode' => 'products_and_description',
                    'parent_id'  => $rootId,
                    '_lft'       => 0,
                    '_rgt'       => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('category_translations')->insert([
                    'category_id' => $parentId,
                    'name'        => $parentName,
                    'slug'        => $parentSlug,
                    'description' => "Shop the best {$parentName} products",
                    'locale'      => 'en',
                ]);
            }

            $categoryMap[$parentName] = $parentId;

            foreach ($children as $childName) {
                $childSlug = 'seed-' . Str::slug($childName);

                $existingChild = DB::table('category_translations')
                    ->where('slug', $childSlug)
                    ->where('locale', 'en')
                    ->value('category_id');

                if ($existingChild) {
                    $childId = $existingChild;
                } else {
                    $childId = DB::table('categories')->insertGetId([
                        'position'   => $position++,
                        'status'     => 1,
                        'display_mode' => 'products_and_description',
                        'parent_id'  => $parentId,
                        '_lft'       => 0,
                        '_rgt'       => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('category_translations')->insert([
                        'category_id' => $childId,
                        'name'        => $childName,
                        'slug'        => $childSlug,
                        'description' => "Discover our {$childName} collection",
                        'locale'      => 'en',
                    ]);
                }

                $categoryMap[$childName] = $childId;
            }
        }

        // Fix nested set tree
        $this->fixNestedSet();

        return $categoryMap;
    }

    /**
     * Rebuild nested set _lft/_rgt values.
     */
    private function fixNestedSet(): void
    {
        // Use Category model to rebuild tree
        $categoryClass = 'Webkul\\Category\\Models\\Category';
        if (class_exists($categoryClass)) {
            $categoryClass::fixTree();
        }
    }

    /**
     * Create products. Returns array of [product_id => ['category' => name, 'price' => float]].
     */
    private function createProducts(int $targetCount, array $categoryMap): array
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $attributes = DB::table('attributes')->get()->keyBy('code');
        $customerGroupIds = DB::table('customer_groups')->pluck('id')->toArray();

        // Collect all product templates into a flat list with category info
        $allTemplates = [];
        foreach ($this->productTemplates as $catName => $templates) {
            if (! isset($categoryMap[$catName])) {
                continue;
            }
            foreach ($templates as $template) {
                $allTemplates[] = [
                    'category_name' => $catName,
                    'category_id'   => $categoryMap[$catName],
                    'template'      => $template,
                ];
            }
        }

        // Find parent category for each leaf
        $leafToParent = [];
        foreach ($this->categoryTree as $parent => $children) {
            foreach ($children as $child) {
                $leafToParent[$child] = $parent;
            }
        }

        $productMap = [];
        $productsBatch = [];
        $productFlatBatch = [];
        $attrValuesBatch = [];
        $channelsBatch = [];
        $inventoriesBatch = [];
        $inventoryIndicesBatch = [];
        $priceIndicesBatch = [];
        $categoriesBatch = [];

        $bar = $this->quietBench ? null : $this->output->createProgressBar($targetCount);
        $bar?->start();

        for ($i = 0; $i < $targetCount; $i++) {
            // Pick template (cycle through, with variation)
            $tplEntry = $allTemplates[$i % count($allTemplates)];
            $tpl = $tplEntry['template'];
            $catName = $tplEntry['category_name'];
            $catId = $tplEntry['category_id'];

            // Add variation suffix for duplicates
            $variant = intdiv($i, count($allTemplates));
            $baseName = $tpl[0];
            $name = $variant > 0 ? "{$baseName} V" . ($variant + 1) : $baseName;

            $sku = 'SEED-' . str_pad($i + 1, 5, '0', STR_PAD_LEFT);
            $urlKey = Str::slug($name) . '-' . $sku;
            $price = round(mt_rand((int)($tpl[1] * 100), (int)($tpl[2] * 100)) / 100, 2);
            $weight = round(mt_rand((int)($tpl[3] * 100), (int)($tpl[4] * 100)) / 100, 2);

            // Some products get special price (20% chance)
            $specialPrice = null;
            if (mt_rand(1, 5) === 1) {
                $specialPrice = round($price * (mt_rand(70, 90) / 100), 2);
            }

            // Featured/new flags
            $featured = mt_rand(1, 4) === 1 ? 1 : 0;
            $new = mt_rand(1, 3) === 1 ? 1 : 0;

            $shortDesc = "High-quality {$baseName}. Perfect for every occasion.";
            $desc = "<p>{$baseName} — premium quality product from our {$catName} collection. "
                . "Designed with attention to detail and built to last. "
                . "Customer satisfaction guaranteed.</p>";

            $productsBatch[] = [
                'sku'                 => $sku,
                'type'                => 'simple',
                'parent_id'           => null,
                'attribute_family_id' => 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ];

            // We'll insert in batches and get IDs after
            $productFlatBatch[] = [
                'sku'                  => $sku,
                'type'                 => 'simple',
                'product_number'       => null,
                'name'                 => $name,
                'short_description'    => $shortDesc,
                'description'          => $desc,
                'url_key'              => $urlKey,
                'new'                  => $new,
                'featured'             => $featured,
                'status'               => 1,
                'meta_title'           => $name,
                'meta_keywords'        => $catName,
                'meta_description'     => $shortDesc,
                'price'                => $price,
                'special_price'        => $specialPrice,
                'special_price_from'   => $specialPrice ? $now : null,
                'special_price_to'     => $specialPrice ? Carbon::now()->addMonths(3)->format('Y-m-d H:i:s') : null,
                'weight'               => $weight,
                'created_at'           => $now,
                'locale'               => 'en',
                'channel'              => 'default',
                'attribute_family_id'  => 1,
                'updated_at'           => $now,
                'parent_id'            => null,
                'visible_individually'  => 1,
            ];

            // Store metadata for behavior generation
            $productMap[] = [
                'category_name' => $catName,
                'price'         => $price,
                'sku'           => $sku,
                'cat_id'        => $catId,
                'parent_cat'    => $leafToParent[$catName] ?? $catName,
            ];

            $bar?->advance();

            // Batch insert every 500 products
            if (count($productsBatch) >= 500 || $i === $targetCount - 1) {
                $this->flushProductBatch(
                    $productsBatch, $productFlatBatch, $productMap,
                    $attributes, $customerGroupIds, $now,
                    $categoryMap, $leafToParent
                );
                $productsBatch = [];
                $productFlatBatch = [];
            }
        }

        $bar?->finish();
        $this->newLine();

        // Build final product map with IDs
        $allProducts = DB::table('products')
            ->where('sku', 'like', 'SEED-%')
            ->pluck('id', 'sku')
            ->toArray();

        $result = [];
        foreach ($productMap as $meta) {
            $pid = $allProducts[$meta['sku']] ?? null;
            if ($pid) {
                $result[$pid] = $meta;
            }
        }

        return $result;
    }

    private function flushProductBatch(
        array $productsBatch,
        array $productFlatBatch,
        array &$productMap,
        $attributes,
        array $customerGroupIds,
        string $now,
        array $categoryMap,
        array $leafToParent,
    ): void {
        DB::table('products')->insert($productsBatch);

        // Get IDs for just-inserted products
        $skus = array_column($productsBatch, 'sku');
        $insertedProducts = DB::table('products')
            ->whereIn('sku', $skus)
            ->pluck('id', 'sku')
            ->toArray();

        // Add product_id to flat data and insert
        $flatWithIds = [];
        $attrValues = [];
        $channels = [];
        $inventories = [];
        $invIndices = [];
        $priceIndices = [];
        $prodCategories = [];

        foreach ($productFlatBatch as $idx => $flat) {
            $productId = $insertedProducts[$flat['sku']] ?? null;
            if (! $productId) continue;

            $flat['product_id'] = $productId;
            $flatWithIds[] = $flat;

            // Categories — leaf + parent (always, trainer needs item_features)
            foreach ($productMap as $pm) {
                if ($pm['sku'] === $flat['sku']) {
                    $prodCategories[] = [
                        'product_id'  => $productId,
                        'category_id' => $pm['cat_id'],
                    ];
                    $parentCat = $pm['parent_cat'];
                    if (isset($categoryMap[$parentCat]) && $categoryMap[$parentCat] !== $pm['cat_id']) {
                        $prodCategories[] = [
                            'product_id'  => $productId,
                            'category_id' => $categoryMap[$parentCat],
                        ];
                    }
                    break;
                }
            }

            // Lean mode: skip storefront-only tables. The recommender only needs
            // products + product_flat (status=1) + product_categories.
            if ($this->lean) {
                continue;
            }

            // Attribute values
            $attrMap = [
                'sku'               => $flat['sku'],
                'name'              => $flat['name'],
                'url_key'           => $flat['url_key'],
                'short_description' => $flat['short_description'],
                'description'       => $flat['description'],
                'price'             => $flat['price'],
                'weight'            => $flat['weight'],
                'status'            => 1,
                'visible_individually' => 1,
                'meta_title'        => $flat['meta_title'],
                'meta_keywords'     => $flat['meta_keywords'],
                'meta_description'  => $flat['meta_description'],
                'new'               => $flat['new'],
                'featured'          => $flat['featured'],
            ];

            if ($flat['special_price']) {
                $attrMap['special_price'] = $flat['special_price'];
                $attrMap['special_price_from'] = $flat['special_price_from'];
                $attrMap['special_price_to'] = $flat['special_price_to'];
            }

            foreach ($attrMap as $code => $value) {
                $attr = $attributes->get($code);
                if (! $attr) continue;

                $typeField = $this->attributeTypeFields[$attr->type] ?? 'text_value';

                $channel = $attr->value_per_channel ? 'default' : null;
                $locale = $attr->value_per_locale ? 'en' : null;

                $uniqueId = implode('|', array_filter([
                    $channel, $locale, (string) $productId, (string) $attr->id,
                ]));

                $row = array_fill_keys(array_values($this->attributeTypeFields), null);
                $row['attribute_id'] = $attr->id;
                $row['product_id'] = $productId;
                $row[$typeField] = $value;
                $row['channel'] = $channel;
                $row['locale'] = $locale;
                $row['unique_id'] = $uniqueId;
                $row['json_value'] = null;

                $attrValues[] = $row;
            }

            // Channel
            $channels[] = [
                'product_id' => $productId,
                'channel_id' => 1,
            ];

            // Inventory
            $qty = mt_rand(10, 200);
            $inventories[] = [
                'product_id'          => $productId,
                'vendor_id'           => 0,
                'inventory_source_id' => 1,
                'qty'                 => $qty,
            ];
            $invIndices[] = [
                'product_id' => $productId,
                'channel_id' => 1,
                'qty'        => $qty,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Price indices for each customer group
            $minPrice = $flat['special_price'] ?? $flat['price'];
            foreach ($customerGroupIds as $groupId) {
                $priceIndices[] = [
                    'product_id'        => $productId,
                    'customer_group_id' => $groupId,
                    'channel_id'        => 1,
                    'min_price'         => $minPrice,
                    'regular_min_price' => $flat['price'],
                    'max_price'         => $flat['price'],
                    'regular_max_price' => $flat['price'],
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }

        }

        // Batch insert all related tables
        if ($flatWithIds) {
            DB::table('product_flat')->insert($flatWithIds);
        }
        if ($attrValues) {
            foreach (array_chunk($attrValues, 1000) as $chunk) {
                DB::table('product_attribute_values')->insert($chunk);
            }
        }
        if ($channels) {
            DB::table('product_channels')->insert($channels);
        }
        if ($inventories) {
            DB::table('product_inventories')->insert($inventories);
        }
        if ($invIndices) {
            DB::table('product_inventory_indices')->insert($invIndices);
        }
        if ($priceIndices) {
            foreach (array_chunk($priceIndices, 1000) as $chunk) {
                DB::table('product_price_indices')->insert($chunk);
            }
        }
        if ($prodCategories) {
            DB::table('product_categories')->insert($prodCategories);
        }
    }

    /**
     * Create test customers. Returns array of [customer_id => persona_type].
     */
    private function createCustomers(int $count): array
    {
        $now = Carbon::now();
        $customers = [];
        $personaKeys = array_keys($this->personas);

        // Build weighted persona distribution
        $weightedPersonas = [];
        foreach ($this->personas as $key => $data) {
            for ($w = 0; $w < $data['weight']; $w++) {
                $weightedPersonas[] = $key;
            }
        }

        $firstNames = [
            'James', 'Mary', 'John', 'Patricia', 'Robert', 'Jennifer', 'Michael', 'Linda',
            'David', 'Elizabeth', 'William', 'Barbara', 'Richard', 'Susan', 'Joseph', 'Jessica',
            'Thomas', 'Sarah', 'Christopher', 'Karen', 'Daniel', 'Lisa', 'Matthew', 'Nancy',
            'Anthony', 'Betty', 'Mark', 'Margaret', 'Donald', 'Sandra', 'Steven', 'Ashley',
            'Paul', 'Kimberly', 'Andrew', 'Emily', 'Joshua', 'Donna', 'Kenneth', 'Michelle',
            'Alexander', 'Olivia', 'Benjamin', 'Emma', 'Samuel', 'Sophia', 'Nathan', 'Ava',
            'Henry', 'Isabella',
        ];

        $lastNames = [
            'Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis',
            'Rodriguez', 'Martinez', 'Hernandez', 'Lopez', 'Gonzalez', 'Wilson', 'Anderson',
            'Thomas', 'Taylor', 'Moore', 'Jackson', 'Martin', 'Lee', 'Perez', 'Thompson',
            'White', 'Harris', 'Sanchez', 'Clark', 'Ramirez', 'Lewis', 'Robinson',
        ];

        $hashedPassword = Hash::make('password');

        for ($i = 1; $i <= $count; $i++) {
            $email = "test{$i}@example.com";

            // Skip if exists
            $existing = DB::table('customers')->where('email', $email)->value('id');
            if ($existing) {
                $persona = $weightedPersonas[array_rand($weightedPersonas)];
                $customers[$existing] = $persona;
                continue;
            }

            $firstName = $firstNames[array_rand($firstNames)];
            $lastName = $lastNames[array_rand($lastNames)];
            $persona = $weightedPersonas[array_rand($weightedPersonas)];

            $customerId = DB::table('customers')->insertGetId([
                'first_name'       => $firstName,
                'last_name'        => $lastName,
                'gender'           => mt_rand(0, 1) ? 'Male' : 'Female',
                'email'            => $email,
                'password'         => $hashedPassword,
                'status'           => 1,
                'is_verified'      => 1,
                'customer_group_id' => 1, // General
                'channel_id'       => 1,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);

            $customers[$customerId] = $persona;
        }

        return $customers;
    }

    /**
     * Generate realistic behavior data based on customer personas.
     */
    private function createBehaviors(int $count, array $customers, array $productMap, array $categoryMap): array
    {
        $now = Carbon::now();
        $stats = ['total' => 0, 'by_type' => []];
        $batch = [];
        $batchSize = 2000;

        // Group products by category name for fast lookup
        $productsByCategory = [];
        foreach ($productMap as $pid => $meta) {
            $productsByCategory[$meta['category_name']][] = $pid;
        }

        $customerIds = array_keys($customers);
        if (empty($customerIds) || empty($productMap)) {
            $this->warn('No customers or products to generate behaviors for.');
            return ['total' => 0, 'by_type' => []];
        }

        $bar = $this->quietBench ? null : $this->output->createProgressBar($count);
        $bar?->start();

        for ($i = 0; $i < $count; $i++) {
            // Pick a random customer
            $customerId = $customerIds[array_rand($customerIds)];
            $persona = $customers[$customerId];
            $personaData = $this->personas[$persona];

            // 70% chance: pick from preferred categories, 30%: random
            if (mt_rand(1, 100) <= 70 && ! empty($personaData['categories'])) {
                $preferredCats = $personaData['categories'];
                $catName = $preferredCats[array_rand($preferredCats)];
                $productsInCat = $productsByCategory[$catName] ?? [];

                if (empty($productsInCat)) {
                    // Fallback to random product
                    $productId = array_rand($productMap);
                } else {
                    $productId = $productsInCat[array_rand($productsInCat)];
                }
            } else {
                $productId = array_rand($productMap);
            }

            // Choose event type with realistic distribution
            $eventType = $this->pickEventType();

            // Spread behaviors over last 30 days
            $daysAgo = mt_rand(0, 30);
            $hoursAgo = mt_rand(0, 23);
            $createdAt = $now->copy()->subDays($daysAgo)->subHours($hoursAgo)->format('Y-m-d H:i:s');

            $metadata = $this->buildMetadata($eventType, $productMap[$productId] ?? []);

            $batch[] = [
                'customer_id' => $customerId,
                'product_id'  => $eventType === BehaviorEventType::Search ? null : $productId,
                'event_type'  => $eventType->value,
                'weight'      => $eventType->weight(),
                'metadata'    => json_encode($metadata),
                'channel_id'  => 1,
                'created_at'  => $createdAt,
                'updated_at'  => $createdAt,
            ];

            $stats['total']++;
            $stats['by_type'][$eventType->value] = ($stats['by_type'][$eventType->value] ?? 0) + 1;

            if (count($batch) >= $batchSize) {
                DB::table('user_behaviors')->insert($batch);
                $batch = [];
            }

            $bar?->advance();
        }

        // Flush remaining
        if (! empty($batch)) {
            DB::table('user_behaviors')->insert($batch);
        }

        $bar?->finish();
        $this->newLine();

        return $stats;
    }

    /**
     * Realistic event type distribution:
     * product_view: 50%, cart_add: 20%, wishlist_add: 10%, purchase: 10%, search: 7%, cart_remove: 3%
     */
    private function pickEventType(): BehaviorEventType
    {
        $rand = mt_rand(1, 100);

        return match (true) {
            $rand <= 50 => BehaviorEventType::ProductView,
            $rand <= 70 => BehaviorEventType::CartAdd,
            $rand <= 80 => BehaviorEventType::WishlistAdd,
            $rand <= 90 => BehaviorEventType::Purchase,
            $rand <= 97 => BehaviorEventType::Search,
            default     => BehaviorEventType::CartRemove,
        };
    }

    private function buildMetadata(BehaviorEventType $type, array $productMeta): ?array
    {
        return match ($type) {
            BehaviorEventType::ProductView => ['source' => 'category_page'],
            BehaviorEventType::CartAdd => ['qty' => mt_rand(1, 3), 'price' => $productMeta['price'] ?? 0],
            BehaviorEventType::CartRemove => ['qty' => 1],
            BehaviorEventType::WishlistAdd => null,
            BehaviorEventType::Purchase => [
                'qty' => mt_rand(1, 2),
                'price' => $productMeta['price'] ?? 0,
                'order_id' => mt_rand(10000, 99999),
            ],
            BehaviorEventType::Search => [
                'term' => $this->randomSearchTerm(),
            ],
        };
    }

    private function randomSearchTerm(): string
    {
        $terms = [
            'laptop', 'phone', 'headphones', 'shoes', 'dress', 'camera', 'book',
            'vitamins', 'chair', 'lamp', 'yoga mat', 'backpack', 'watch',
            'skincare', 'protein', 'bluetooth', 'wireless', 'organic',
            'kitchen', 'running', 'pillow', 'jacket', 'sunglasses', 'bike',
        ];

        return $terms[array_rand($terms)];
    }

    /**
     * Build real orders out of the purchase events already recorded.
     *
     * Deriving them from behaviours rather than inventing them separately keeps
     * the two sources consistent: a product that "sold" in the order tables is
     * one somebody actually recorded buying.
     */
    private function createOrders(int $targetCount): int
    {
        $purchases = DB::table('user_behaviors')
            ->join('customers', 'customers.id', '=', 'user_behaviors.customer_id')
            ->join('product_flat', 'product_flat.product_id', '=', 'user_behaviors.product_id')
            ->join('products', 'products.id', '=', 'user_behaviors.product_id')
            ->where('user_behaviors.event_type', BehaviorEventType::Purchase->value)
            ->whereNotNull('user_behaviors.product_id')
            ->select(
                'user_behaviors.customer_id',
                'user_behaviors.product_id',
                'user_behaviors.created_at',
                'customers.email',
                'customers.first_name',
                'customers.last_name',
                'product_flat.name as product_name',
                'product_flat.price',
                'products.sku',
                'products.type as product_type',
            )
            ->orderBy('user_behaviors.created_at')
            ->get();

        if ($purchases->isEmpty()) {
            $this->warn('  No purchase behaviours to build orders from.');

            return 0;
        }

        // One order per customer per day: a person buying three things in an
        // afternoon placed one order, not three.
        // Most recent baskets, not the earliest: a window that stops short of
        // today leaves week-on-week comparisons with nothing to compare.
        $baskets = $purchases->groupBy(fn ($p) => $p->customer_id.'|'.substr((string) $p->created_at, 0, 10))
            ->take(-$targetCount);

        $nextIncrement = (int) (DB::table('orders')->max('increment_id') ?? 0);
        $statuses = ['completed', 'completed', 'completed', 'processing', 'pending', 'canceled'];
        $bar = $this->quietBench ? null : $this->output->createProgressBar($baskets->count());
        $bar?->start();
        $created = 0;

        foreach ($baskets as $items) {
            $first = $items->first();
            $placedAt = Carbon::parse($first->created_at);
            $subTotal = 0.0;
            $qtyTotal = 0;

            foreach ($items as $item) {
                $subTotal += (float) $item->price;
                $qtyTotal++;
            }

            $orderId = DB::table('orders')->insertGetId([
                'increment_id' => ++$nextIncrement,
                'status' => $statuses[$created % count($statuses)],
                'channel_name' => 'Default',
                'is_guest' => 0,
                'customer_email' => $first->email,
                'customer_first_name' => $first->first_name,
                'customer_last_name' => $first->last_name,
                'customer_id' => $first->customer_id,
                'customer_type' => \Webkul\Customer\Models\Customer::class,
                'shipping_method' => 'free_free',
                'shipping_title' => 'Free Shipping - Free Shipping',
                'shipping_description' => 'Free Shipping',
                'total_item_count' => $items->count(),
                'total_qty_ordered' => $qtyTotal,
                'base_currency_code' => 'USD',
                'channel_currency_code' => 'USD',
                'order_currency_code' => 'USD',
                'grand_total' => $subTotal,
                'base_grand_total' => $subTotal,
                'sub_total' => $subTotal,
                'base_sub_total' => $subTotal,
                'sub_total_incl_tax' => $subTotal,
                'base_sub_total_incl_tax' => $subTotal,
                'channel_id' => 1,
                'channel_type' => \Webkul\Core\Models\Channel::class,
                'created_at' => $placedAt,
                'updated_at' => $placedAt,
            ]);

            $orderItems = [];
            foreach ($items as $item) {
                $orderItems[] = [
                    'sku' => $item->sku,
                    'type' => $item->product_type,
                    'name' => $item->product_name,
                    'weight' => 0,
                    'total_weight' => 0,
                    'qty_ordered' => 1,
                    'price' => $item->price,
                    'base_price' => $item->price,
                    'total' => $item->price,
                    'base_total' => $item->price,
                    'price_incl_tax' => $item->price,
                    'base_price_incl_tax' => $item->price,
                    'total_incl_tax' => $item->price,
                    'base_total_incl_tax' => $item->price,
                    'product_id' => $item->product_id,
                    'product_type' => \Webkul\Product\Models\Product::class,
                    'order_id' => $orderId,
                    'additional' => json_encode(['locale' => 'en', 'quantity' => 1]),
                    'created_at' => $placedAt,
                    'updated_at' => $placedAt,
                ];
            }
            DB::table('order_items')->insert($orderItems);

            foreach (['order_billing', 'order_shipping'] as $addressType) {
                DB::table('addresses')->insert([
                    'address_type' => $addressType,
                    'customer_id' => $first->customer_id,
                    'order_id' => $orderId,
                    'first_name' => $first->first_name,
                    'last_name' => $first->last_name,
                    'address' => '1 Test Street',
                    'city' => 'Testville',
                    'state' => 'CA',
                    'country' => 'US',
                    'postcode' => '90001',
                    'email' => $first->email,
                    'phone' => '5550000000',
                    'created_at' => $placedAt,
                    'updated_at' => $placedAt,
                ]);
            }

            DB::table('order_payment')->insert([
                'order_id' => $orderId,
                'method' => 'cashondelivery',
                'method_title' => 'Cash On Delivery',
                'created_at' => $placedAt,
                'updated_at' => $placedAt,
            ]);

            $created++;
            $bar?->advance();
        }

        $bar?->finish();
        $this->newLine();

        return $created;
    }
}
