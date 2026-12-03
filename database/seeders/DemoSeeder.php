<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StockReason;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Made-up demo store: Tibay Hardware, Tagum + Panabo. All logins use the password "password".
 * Sales history is added by DemoSalesSeeder (needs SaleService).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(2026);

        $tagum = Branch::create(['name' => 'Tagum', 'receipt_prefix' => 'A', 'address' => '[Branch address]', 'phone' => '[Phone]']);
        $panabo = Branch::create(['name' => 'Panabo', 'receipt_prefix' => 'P', 'address' => '[Branch address]', 'phone' => '[Phone]']);

        $people = [
            ['Ramon Villanueva', 'ramon', Role::Owner, null],
            ['Ana Lim', 'ana', Role::Manager, $tagum],
            ['Carlo Bautista', 'carlo', Role::Manager, $panabo],
            ['Liza Ramos', 'liza', Role::Cashier, $tagum],
            ['Mark Santos', 'mark', Role::Cashier, $tagum],
            ['Jun Mercado', 'jun', Role::Cashier, $panabo],
        ];
        foreach ($people as [$name, $login, $role, $branch]) {
            User::create([
                'name' => $name, 'email' => "{$login}@tibay.test", 'password' => 'password',
                'role' => $role, 'branch_id' => $branch?->id, 'email_verified_at' => now(),
            ]);
        }
        $owner = User::where('email', 'ramon@tibay.test')->first();

        $stock = app(StockService::class);
        DB::transaction(function () use ($tagum, $panabo, $owner, $stock) {
            foreach ($this->catalog() as [$category, $sku, $name, $unit, $price, $low, $extra]) {
                $product = Product::create([
                    'category_id' => Category::firstOrCreate(['name' => $category])->id,
                    'sku' => $sku, 'name' => $name, 'base_unit' => $unit,
                    'price' => $price, 'cost' => intdiv($price * 78, 100), 'low_stock_level' => $low * 1000,
                ]);
                if ($extra) {
                    $product->units()->create($extra);
                }
                foreach ([$tagum, $panabo] as $i => $branch) {
                    // Tagum (main) holds more; a few items start low so the dashboard has something to show.
                    $qty = mt_rand(0, 9) === 0 ? mt_rand(0, $low) : mt_rand($low * 2, $low * ($i === 0 ? 8 : 4));
                    $stock->change($product, $branch, $qty * 1000, StockReason::Adjustment, $owner, null, 'Opening stock');
                }
            }
        });
    }

    /** @return list<array{string,string,string,string,int,int,?array}> category, sku, name, unit, price (centavos), low level, extra unit */
    private function catalog(): array
    {
        $rows = [];
        $add = function (string $cat, string $sku, string $name, string $unit, int $pesos, int $low, ?array $extra = null) use (&$rows) {
            $rows[] = [$cat, $sku, $name, $unit, $pesos * 100, $low, $extra];
        };

        $add('Cement & steel', 'CEM-040', 'Portland Cement 40kg', 'bag', 265, 20);
        $add('Cement & steel', 'CEM-W25', 'White Cement 25kg', 'bag', 540, 5);
        $add('Cement & steel', 'SND-CUB', 'Washed Sand', 'cubic meter', 1450, 3);
        $add('Cement & steel', 'GRV-CUB', 'Gravel 3/4"', 'cubic meter', 1650, 3);
        foreach ([[4, 16], [5, 19], [6, 24]] as [$in, $p]) {
            $add('Cement & steel', "CHB-00{$in}", "Concrete Hollow Block {$in}\"", 'piece', $p, 300);
        }
        foreach ([[10, 185], [12, 265], [16, 470], [20, 735]] as [$mm, $p]) {
            $add('Cement & steel', "RSB-0{$mm}", "Deformed Bar {$mm}mm x 6m", 'piece', $p, 40);
        }
        foreach (['1"x1"' => 410, '1.5"x1.5"' => 560, '2"x2"' => 780] as $size => $p) {
            $add('Cement & steel', 'ANG-'.substr(md5($size), 0, 4), "Angle Bar {$size} x 6m", 'piece', $p, 10);
        }
        foreach (['1/2"' => 95, '3/4"' => 120, '1"' => 165] as $size => $p) {
            $add('Cement & steel', 'GIP-'.substr(md5($size), 0, 4), "G.I. Pipe {$size} x 6m", 'piece', $p * 5, 10);
        }

        foreach ([1 => 105, 1.5 => 100, 2 => 95, 2.5 => 95, 3 => 92, 4 => 92, 5 => 92, 6 => 92] as $in => $p) {
            $code = str_replace('.', '', (string) $in);
            $add('Nails & screws', "NAI-{$code}", "Common Nails {$in}\"", 'kilo', $p, 20, ['name' => 'box (25 kg)', 'factor' => 25000, 'price' => $p * 2400]);
            $add('Nails & screws', "CNC-{$code}", "Concrete Nails {$in}\"", 'kilo', $p + 45, 5);
        }
        $add('Nails & screws', 'NAI-UMB', 'Umbrella Nails (roofing)', 'kilo', 140, 10);
        $add('Nails & screws', 'WIR-G16', 'G.I. Tie Wire #16', 'kilo', 110, 10, ['name' => 'roll (20 kg)', 'factor' => 20000, 'price' => 210000]);
        foreach (['6x1"', '6x1.5"', '8x1"', '8x1.5"', '8x2"', '10x2"', '10x2.5"', '10x3"', '12x2"', '12x3"'] as $s) {
            $add('Nails & screws', 'SCR-W'.substr(md5($s), 0, 4), "Wood Screw {$s}", 'piece', 2, 200, ['name' => 'box (100 pcs)', 'factor' => 100000, 'price' => 15000]);
            $add('Nails & screws', 'SCR-G'.substr(md5($s), 0, 4), "Gypsum Screw {$s}", 'piece', 1, 300, ['name' => 'box (1000 pcs)', 'factor' => 1000000, 'price' => 65000]);
        }
        foreach (['1/4"', '5/16"', '3/8"', '1/2"', '5/8"', '3/4"'] as $i => $s) {
            $add('Nails & screws', 'BLT-'.substr(md5($s), 0, 4), "Machine Bolt {$s} x 2\"", 'piece', 8 + $i * 4, 50);
            $add('Nails & screws', 'ANC-'.substr(md5($s), 0, 4), "Expansion Anchor {$s}", 'piece', 12 + $i * 5, 50);
        }

        $sizes = ['1/2"' => 1, '3/4"' => 1.4, '1"' => 2, '1-1/2"' => 3.2, '2"' => 4.5, '3"' => 7, '4"' => 9.5];
        foreach ($sizes as $s => $m) {
            $k = substr(md5($s), 0, 4);
            $add('Plumbing', "PVC-P{$k}", "PVC Pipe {$s} x 3m", 'piece', (int) round(120 * $m), 20);
            $add('Plumbing', "PVC-E{$k}", "PVC Elbow {$s}", 'piece', (int) round(15 * $m), 50);
            $add('Plumbing', "PVC-T{$k}", "PVC Tee {$s}", 'piece', (int) round(20 * $m), 40);
            $add('Plumbing', "PVC-C{$k}", "PVC Coupling {$s}", 'piece', (int) round(12 * $m), 40);
            $add('Plumbing', "PVC-A{$k}", "PVC Male Adapter {$s}", 'piece', (int) round(14 * $m), 30);
            $add('Plumbing', "PVC-X{$k}", "PVC End Cap {$s}", 'piece', (int) round(10 * $m), 30);
            $add('Plumbing', "PVC-R{$k}", "PVC Reducer {$s}", 'piece', (int) round(18 * $m), 20);
        }
        foreach (['1/2"' => 185, '3/4"' => 260, '1"' => 380] as $s => $p) {
            $add('Plumbing', 'VLV-'.substr(md5($s), 0, 4), "Ball Valve {$s}", 'piece', $p, 10);
            $add('Plumbing', 'GTV-'.substr(md5($s), 0, 4), "Gate Valve {$s}", 'piece', $p + 90, 5);
        }
        foreach (['Faucet Brass 1/2"' => 320, 'Faucet Plastic 1/2"' => 95, 'Shower Head Set' => 450, 'Flexible Hose 16"' => 140, 'Teflon Tape' => 15, 'PVC Solvent Cement 100cc' => 85, 'Floor Drain 4"' => 120, 'P-Trap 1-1/2"' => 160, 'Water Closet Set' => 4200, 'Lavatory Set' => 2100] as $n => $p) {
            $add('Plumbing', 'PLB-'.substr(md5($n), 0, 4), $n, 'piece', $p, 5);
        }

        foreach (['2.0mm²' => 22, '3.5mm²' => 38, '5.5mm²' => 58, '8.0mm²' => 88, '14mm²' => 145, '22mm²' => 225] as $s => $p) {
            $add('Electrical', 'WIR-'.substr(md5($s), 0, 4), "THHN Wire {$s}", 'meter', $p, 150, ['name' => 'roll (150 m)', 'factor' => 150000, 'price' => (int) round($p * 142) * 100]);
        }
        foreach (['Convenience Outlet 2-gang' => 120, 'Convenience Outlet 3-gang' => 165, 'Switch 1-gang' => 85, 'Switch 2-gang' => 120, 'Switch 3-gang' => 155, 'Utility Box 2x4' => 25, 'Junction Box 4x4' => 35, 'PVC Conduit 1/2" x 3m' => 70, 'PVC Conduit 3/4" x 3m' => 95, 'Electrical Tape' => 35, 'LED Bulb 9W' => 95, 'LED Bulb 12W' => 125, 'LED Tube 18W' => 220, 'Circuit Breaker 20A' => 420, 'Circuit Breaker 30A' => 450, 'Circuit Breaker 60A' => 650, 'Panel Board 4-branch' => 1350, 'Extension Cord 3m' => 260, 'Extension Cord 5m' => 340, 'Receptacle Lamp Holder' => 45] as $n => $p) {
            $add('Electrical', 'ELC-'.substr(md5($n), 0, 4), $n, 'piece', $p, 10);
        }

        foreach (['1/4"' => 420, '1/2"' => 690, '3/4"' => 980] as $s => $p) {
            $add('Wood & board', 'PLY-'.substr(md5($s), 0, 4), "Plywood {$s} 4x8 ft", 'sheet', $p, 15);
            $add('Wood & board', 'MPL-'.substr(md5($s), 0, 4), "Marine Plywood {$s} 4x8 ft", 'sheet', (int) round($p * 1.45), 8);
        }
        foreach (['2x2x8' => 110, '2x3x8' => 165, '2x4x8' => 220, '2x4x10' => 275, '2x6x10' => 410, '2x6x12' => 495, '2x8x12' => 660, '1x2x8' => 55, '1x3x8' => 80, '1x4x8' => 105] as $s => $p) {
            $add('Wood & board', 'LUM-'.substr(md5($s), 0, 4), "Coco Lumber {$s}", 'piece', $p, 30);
            $add('Wood & board', 'GLM-'.substr(md5($s), 0, 4), "Good Lumber {$s}", 'piece', (int) round($p * 1.8), 10);
        }
        foreach (['Gypsum Board 1/2" 4x8' => 520, 'Fiber Cement Board 4.5mm 4x8' => 480, 'Hardiflex 6mm 4x8' => 610, 'Metal Furring 0.5mm' => 95, 'Metal Stud 0.5mm' => 110, 'Wall Angle 0.5mm' => 65] as $n => $p) {
            $add('Wood & board', 'BRD-'.substr(md5($n), 0, 4), $n, 'piece', $p, 20);
        }

        foreach (['White', 'Ivory', 'Sky Blue', 'Mint Green', 'Light Gray', 'Beige', 'Black', 'Red Oxide', 'Lemon Yellow', 'Terracotta'] as $c) {
            $k = substr(md5($c), 0, 4);
            $add('Paint', "PNT-L{$k}", "Latex Paint {$c} 4L", 'can', 680, 6);
            $add('Paint', "PNT-E{$k}", "Enamel Paint {$c} 1L", 'can', 340, 6);
            $add('Paint', "PNT-G{$k}", "Gloss Enamel {$c} 4L", 'can', 1150, 3);
        }
        foreach (['Paint Thinner 1L' => 140, 'Lacquer Thinner 1L' => 190, 'Primer Red Oxide 1L' => 290, 'Concrete Primer 4L' => 820, 'Waterproofing 4L' => 1450, 'Wood Putty 1/2 pint' => 95, 'Paint Brush 2"' => 45, 'Paint Brush 4"' => 85, 'Paint Roller 7"' => 160, 'Paint Tray' => 120, 'Masking Tape 1"' => 45, 'Sandpaper #100' => 18] as $n => $p) {
            $add('Paint', 'PNS-'.substr(md5($n), 0, 4), $n, 'piece', $p, 10);
        }

        foreach (['Claw Hammer 16oz' => 380, 'Rubber Mallet' => 260, 'Hacksaw Frame' => 290, 'Hacksaw Blade' => 45, 'Wood Saw 22"' => 420, 'Measuring Tape 5m' => 180, 'Measuring Tape 7.5m' => 260, 'Spirit Level 24"' => 450, 'Screwdriver Set 6pc' => 350, 'Pliers Combination 8"' => 280, 'Long Nose Pliers 6"' => 240, 'Adjustable Wrench 10"' => 390, 'Pipe Wrench 14"' => 650, 'Tin Snips 10"' => 420, 'Utility Cutter' => 85, 'Chalk Line' => 160, 'Trowel 7"' => 140, 'Shovel Pointed' => 420, 'Wheelbarrow' => 3200, 'Steel Brush' => 75, 'Safety Gloves' => 60, 'Safety Goggles' => 120, 'Hard Hat' => 250, 'Cordless Drill 12V' => 2650, 'Angle Grinder 4"' => 1850, 'Cutting Disc 4"' => 45, 'Drill Bit Set' => 320, 'Ladder Aluminum 6ft' => 2900, 'Caulking Gun' => 180, 'Silicone Sealant Clear' => 160, 'Silicone Sealant White' => 160, 'Bolo' => 280, 'Pick Mattock' => 650, 'Crowbar 24"' => 390, 'Vise Grip 10"' => 420, 'Allen Key Set' => 190, 'Socket Wrench Set' => 1450, 'Bolt Cutter 18"' => 980, 'Staple Gun' => 360, 'Glue Gun' => 280, 'Soldering Iron 40W' => 320, 'Multitester' => 690, 'Wire Stripper' => 260, 'Jigsaw 400W' => 2100, 'Circular Saw 7"' => 3400] as $n => $p) {
            $add('Tools', 'TLS-'.substr(md5($n), 0, 4), $n, 'piece', $p, 4);
        }

        foreach (['Door Knob Lockset' => 450, 'Padlock 40mm' => 220, 'Padlock 50mm' => 290, 'Door Hinge 4"' => 65, 'Door Hinge 3"' => 45, 'Barrel Bolt 4"' => 55, 'Cabinet Handle' => 35, 'Drawer Slide 16"' => 260, 'Door Closer' => 1150, 'Hasp & Staple 4"' => 50, 'Chain 3mm' => 70, 'Rope Nylon 1/4"' => 18, 'Corrugated G.I. Sheet Ga.26 8ft' => 420, 'Corrugated G.I. Sheet Ga.26 10ft' => 520, 'Gutter Ga.24 10ft' => 380, 'Roofing Nails w/ Washer' => 6, 'Plastic Sheet Clear (per meter)' => 35, 'Welding Rod 1/8"' => 210, 'Corrugated G.I. Sheet Ga.24 8ft' => 560, 'Corrugated G.I. Sheet Ga.24 10ft' => 690, 'Tile Adhesive 25kg' => 380, 'Tile Grout White 2kg' => 95, 'Tile Grout Gray 2kg' => 95, 'Tile Grout Beige 2kg' => 95, 'Floor Tile 60x60 Gray' => 85, 'Floor Tile 40x40 Beige' => 48, 'Wall Tile 30x30 White' => 38, 'Wall Tile 20x30 Blue' => 32] as $n => $p) {
            $unit = str_contains($n, 'per meter') || str_contains($n, 'Chain') || str_contains($n, 'Rope') ? 'meter' : 'piece';
            $add('Hardware fittings', 'HFT-'.substr(md5($n), 0, 4), $n, $unit, $p, 10);
        }

        return $rows;
    }
}
