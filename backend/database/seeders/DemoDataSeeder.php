<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use App\Models\Merchant;
use App\Models\PromoCode;
use App\Models\SpiceLevel;
use App\Models\Table;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Carbon\Carbon;

class DemoDataSeeder extends Seeder
{
    /**
     * Foto dari Wikimedia Commons (CC BY / CC BY-SA; atribusi di halaman berkas
     * commons.wikimedia.org/wiki/File:<nama>). Thumbnail hanya tersedia pada
     * ukuran standar (mis. 500px); ukuran lain ditolak 400.
     */
    private const IMG = 'https://upload.wikimedia.org/wikipedia/commons/thumb/';

    /** Pilihan porsi per jenis menu: [nama, tambahan harga]. */
    private const PORTIONS = [
        'makanan' => [['Biasa', 0], ['Jumbo', 15000]],
        'sate' => [['10 Tusuk', 0], ['15 Tusuk', 12000]],
        'kuah' => [['Biasa', 0], ['Jumbo', 12000]],
        'kudapan' => [['Isi 3', 0], ['Isi 5', 8000]],
        'minuman' => [['Regular', 0], ['Large', 5000]],
    ];

    /**
     * Seed data demo sesuai PRD MejaKu.
     * Memakai model (bukan DB::table) agar setiap dokumen mendapat ID integer.
     */
    public function run(): void
    {
        if (Merchant::query()->exists()) {
            $this->command?->info('Data demo sudah ada, DemoDataSeeder dilewati.');

            return;
        }

        $now = Carbon::now();

        // =============================================
        // 1. Merchant: Warung Bali Dwi
        // =============================================
        $merchant = Merchant::create([
            'name' => 'Warung Bali Dwi',
            'description' => 'Warung masakan Bali autentik dengan cita rasa khas Pulau Dewata. Menyajikan berbagai hidangan tradisional Bali yang dimasak dengan bumbu rempah pilihan.',
            'address' => 'Jakarta Culinary Hall, Pujasera Utama Blok B',
            'image' => null,
            'is_active' => true,
        ]);

        // =============================================
        // 2. Menu (5 kategori, sama dengan FE pelanggan)
        // =============================================
        foreach ($this->menus() as $menu) {
            $item = MenuItem::create([
                'merchant_id' => $merchant->id,
                'category' => $menu['category'],
                'name' => $menu['name'],
                'slug' => Str::slug($menu['name']),
                'description' => $menu['description'],
                'base_price' => $menu['price'],
                'stock' => $menu['stock'],
                'has_spice_option' => $menu['spicy'],
                'rating' => $menu['rating'],
                'rating_count' => $menu['rating_count'],
                'image' => self::IMG . $menu['image'],
                'is_available' => true,
            ]);

            foreach (self::PORTIONS[$menu['portion']] as $i => [$name, $surcharge]) {
                $item->portions()->create(['name' => $name, 'surcharge' => $surcharge, 'sort_order' => $i + 1]);
            }

            foreach ($menu['addons'] as $i => [$name, $price]) {
                $item->addons()->create(['name' => $name, 'price' => $price, 'sort_order' => $i + 1]);
            }
        }

        // =============================================
        // 3. Spice Levels (Tingkat Pedas)
        // =============================================
        foreach ([
            ['name' => 'Tidak Pedas', 'level' => 0, 'sort_order' => 1],
            ['name' => 'Sedang', 'level' => 1, 'sort_order' => 2],
            ['name' => 'Pedas', 'level' => 2, 'sort_order' => 3],
            ['name' => 'Sangat Pedas', 'level' => 3, 'sort_order' => 4],
        ] as $level) {
            SpiceLevel::create($level);
        }

        // =============================================
        // 4. Meja
        // =============================================
        foreach ([
            ['code' => 'A12', 'floor' => 'Lantai 2', 'is_active' => true],
            ['code' => 'B05', 'floor' => 'Lantai 1', 'is_active' => true],
            ['code' => 'C08', 'floor' => 'Lantai 3', 'is_active' => true],
        ] as $table) {
            Table::create($table);
        }

        // =============================================
        // 5. Promo Codes (aktif untuk checkout)
        // =============================================
        PromoCode::create([
            'code' => 'MEJAKU10',
            'type' => 'percentage',
            'value' => 10,
            'min_order' => 50000,
            'max_discount' => 15000,
            'is_active' => true,
            'valid_from' => $now,
            'valid_until' => $now->copy()->addMonths(3),
        ]);

        PromoCode::create([
            'code' => 'HEMAT5K',
            'type' => 'fixed',
            'value' => 5000,
            'min_order' => 30000,
            'max_discount' => null,
            'is_active' => true,
            'valid_from' => $now,
            'valid_until' => $now->copy()->addMonths(3),
        ]);
    }

    private function menus(): array
    {
        $m = fn (string $category, string $portion, string $name, int $price, int $stock, bool $spicy, float $rating, int $ratingCount, string $image, string $description, array $addons = []) =>
            compact('category', 'portion', 'name', 'price', 'stock', 'spicy', 'rating', 'ratingCount', 'image', 'description', 'addons') + ['rating_count' => $ratingCount];

        return [
            // ---------- Makanan Utama ----------
            $m('makanan-utama', 'makanan', 'Nasi Campur Bali Agung', 58000, 50, true, 4.8, 256,
                '2/25/Plate_of_nasi_campur_%28Mandarin_Oriental_Hotel_Mahapahit%2C_Surabaya%2C_Indonesia%29.png/500px-Plate_of_nasi_campur_%28Mandarin_Oriental_Hotel_Mahapahit%2C_Surabaya%2C_Indonesia%29.png',
                'Nasi campur khas Bali dengan lauk lengkap: ayam betutu suwir, sate lilit, lawar merah, sambal matah, dan kerupuk kulit. Disajikan dengan nasi putih hangat dan sayur urap segar.',
                [['Ekstra Sambal Matah', 5000], ['Sate Lilit Tuna', 8000], ['Kulit Ayam Bali Renyah', 12000]]),
            $m('makanan-utama', 'makanan', 'Ayam Betutu Gilimanuk', 65000, 30, true, 4.9, 189,
                '2/21/Bebek_Betutu.jpg/500px-Bebek_Betutu.jpg',
                'Ayam kampung utuh dimasak perlahan dengan bumbu base genep khas Bali hingga meresap ke tulang. Disajikan dengan plecing kangkung dan nasi putih.',
                [['Telur Pindang', 6000], ['Ekstra Plecing Kangkung', 8000], ['Nasi Tambah', 6000]]),
            $m('makanan-utama', 'makanan', 'Babi Guling Ubud', 70000, 25, true, 4.9, 214,
                '0/09/Panggang_1.JPG/500px-Panggang_1.JPG',
                'Babi guling panggang kulit renyah dengan lawar, urutan (sosis Bali), sayur ares, dan sambal embe. Ikon kuliner Ubud.',
                [['Ekstra Kulit Renyah', 15000], ['Urutan Bali', 12000], ['Nasi Tambah', 6000]]),
            $m('makanan-utama', 'makanan', 'Nasi Goreng Kampung', 38000, 60, true, 4.6, 312,
                'c/c7/Nasi_Goreng_Kampung_%2811967588375%29.jpg/500px-Nasi_Goreng_Kampung_%2811967588375%29.jpg',
                'Nasi goreng terasi ala kampung dengan teri medan, sayur, telur mata sapi, kerupuk, dan acar segar.',
                [['Telur Ceplok Tambahan', 5000], ['Ayam Suwir', 10000], ['Sate Ayam 3 Tusuk', 12000]]),
            $m('makanan-utama', 'makanan', 'Bebek Goreng Bumbu Bali', 62000, 25, true, 4.7, 143,
                'a/aa/Nasi_bebek_goreng_Ubud_Bali.JPG/500px-Nasi_bebek_goreng_Ubud_Bali.JPG',
                'Bebek muda diungkep bumbu kuning Bali lalu digoreng garing. Disajikan dengan sambal matah, lalapan, dan nasi hangat.',
                [['Ekstra Sambal Matah', 5000], ['Lalapan Tambahan', 4000], ['Nasi Tambah', 6000]]),
            $m('makanan-utama', 'makanan', 'Nasi Jinggo', 15000, 80, true, 4.5, 402,
                '0/08/Nasi_jinggo.jpg/500px-Nasi_jinggo.jpg',
                'Nasi bungkus daun pisang porsi mungil khas Denpasar berisi ayam suwir pedas, tempe kering, mi goreng, dan sambal.',
                [['Telur Pindang', 6000], ['Sate Lilit 2 Tusuk', 8000]]),

            // ---------- Sate & Bakaran ----------
            $m('sate-bakaran', 'sate', 'Sate Lilit Ikan Tenggiri', 42000, 40, true, 4.8, 167,
                '6/6d/Sate_lilit.jpg/500px-Sate_lilit.jpg',
                'Daging ikan tenggiri cincang berbumbu base genep dan kelapa parut, dililit pada batang serai lalu dibakar arang.',
                [['Nasi Putih', 6000], ['Sambal Matah', 5000], ['Lawar Kacang', 9000]]),
            $m('sate-bakaran', 'sate', 'Sate Ayam Madura', 35000, 50, false, 4.7, 286,
                '8/8b/Sate_ayam-1.JPG/500px-Sate_ayam-1.JPG',
                'Sate ayam bakar dengan bumbu kacang kental, kecap manis, irisan bawang merah, dan lontong.',
                [['Lontong Tambahan', 5000], ['Ekstra Bumbu Kacang', 4000], ['Nasi Putih', 6000]]),
            $m('sate-bakaran', 'sate', 'Sate Kambing Muda', 55000, 30, false, 4.6, 98,
                'e/e2/Mutton_satay_from_H._Faqih%2C_Jombang%2C_2017-09-19_01.jpg/500px-Mutton_satay_from_H._Faqih%2C_Jombang%2C_2017-09-19_01.jpg',
                'Sate daging kambing muda empuk dengan kecap, sambal rawit, tomat, dan bawang merah segar.',
                [['Gulai Kambing Mini', 15000], ['Nasi Putih', 6000]]),
            $m('sate-bakaran', 'makanan', 'Ikan Bakar Jimbaran', 85000, 20, true, 4.8, 121,
                'e/ec/Gurame_bakar_kecap_2.JPG/500px-Gurame_bakar_kecap_2.JPG',
                'Ikan segar bakar bumbu Jimbaran dengan olesan kecap dan sambal tomat, disajikan dengan plecing dan nasi.',
                [['Kerang Bakar', 20000], ['Cumi Bakar', 25000], ['Nasi Tambah', 6000]]),
            $m('sate-bakaran', 'makanan', 'Ayam Taliwang', 55000, 30, true, 4.7, 156,
                '4/4c/Ayam_bakar_khas_Taliwang_2.JPG/500px-Ayam_bakar_khas_Taliwang_2.JPG',
                'Ayam kampung bakar bumbu cabai merah dan terasi khas Lombok, pedas gurih, dengan beberuk terong dan plecing.',
                [['Beberuk Terong', 7000], ['Plecing Kangkung', 8000], ['Nasi Tambah', 6000]]),

            // ---------- Hidangan Berkuah ----------
            $m('hidangan-berkuah', 'kuah', 'Soto Ayam Lamongan', 32000, 50, false, 4.6, 233,
                '0/05/Soto_ayam.JPG/500px-Soto_ayam.JPG',
                'Soto ayam kuah kuning bening dengan suwiran ayam, soun, telur rebus, koya gurih, dan perasan jeruk nipis.',
                [['Telur Rebus', 5000], ['Ekstra Koya', 3000], ['Nasi Putih', 6000]]),
            $m('hidangan-berkuah', 'kuah', 'Sop Buntut Sapi', 78000, 20, false, 4.8, 141,
                'a/af/Oxtail_soup_with_sliced_bread-93321.jpg/500px-Oxtail_soup_with_sliced_bread-93321.jpg',
                'Buntut sapi empuk dalam kaldu bening rempah dengan wortel, kentang, tomat, dan taburan bawang goreng.',
                [['Emping', 5000], ['Nasi Putih', 6000]]),
            $m('hidangan-berkuah', 'kuah', 'Rawon Daging', 45000, 35, false, 4.7, 118,
                '0/02/Rawon_Setan_II.jpg/500px-Rawon_Setan_II.jpg',
                'Sup daging sapi berkuah hitam kluwek khas Jawa Timur dengan tauge pendek, telur asin, dan sambal.',
                [['Telur Asin', 7000], ['Empal Goreng', 12000], ['Nasi Putih', 6000]]),
            $m('hidangan-berkuah', 'kuah', 'Bakso Urat Spesial', 30000, 60, false, 4.6, 357,
                '2/28/Bakso_mi_bihun.jpg/500px-Bakso_mi_bihun.jpg',
                'Bakso urat sapi dengan mi kuning, bihun, sawi, dan kuah kaldu sapi gurih ditabur seledri dan bawang goreng.',
                [['Bakso Telur', 8000], ['Tahu Bakso', 6000], ['Pangsit Goreng', 5000]]),
            $m('hidangan-berkuah', 'kuah', 'Sayur Asem Jakarta', 22000, 40, false, 4.4, 76,
                '5/58/Sayur_asem_vegetable_soup.jpg/500px-Sayur_asem_vegetable_soup.jpg',
                'Sayur asem segar berisi jagung, labu siam, kacang panjang, dan melinjo. Cocok jadi pendamping ikan bakar.',
                [['Ikan Asin', 7000], ['Tempe Goreng', 5000], ['Nasi Putih', 6000]]),

            // ---------- Kudapan & Snack ----------
            $m('kudapan-snack', 'kudapan', 'Pisang Goreng Madu', 18000, 50, false, 4.7, 198,
                '9/9f/Banana_Fritters_and_tea.jpg/500px-Banana_Fritters_and_tea.jpg',
                'Pisang kepok goreng tepung renyah disiram madu hutan dan taburan keju parut.',
                [['Ekstra Keju', 5000], ['Es Krim Vanila', 8000]]),
            $m('kudapan-snack', 'kudapan', 'Lumpia Semarang', 25000, 40, false, 4.6, 87,
                '2/24/Loenpia_Gang_Lombok_Semarang.jpg/500px-Loenpia_Gang_Lombok_Semarang.jpg',
                'Lumpia goreng isi rebung, telur, dan udang dengan saus tauco manis serta daun bawang segar.',
                [['Saus Tambahan', 3000]]),
            $m('kudapan-snack', 'kudapan', 'Klepon Pandan', 15000, 60, false, 4.8, 142,
                '5/50/Klepon_Khas_Tulungagung.jpg/500px-Klepon_Khas_Tulungagung.jpg',
                'Bola ketan pandan isi gula merah cair yang lumer di mulut, dibalut kelapa parut gurih.',
                [['Kelapa Parut Ekstra', 2000]]),
            $m('kudapan-snack', 'kudapan', 'Tempe Mendoan', 15000, 70, true, 4.5, 165,
                'b/b7/Mendoan.jpg/500px-Mendoan.jpg',
                'Tempe tipis dibalut adonan tepung berbumbu, digoreng setengah matang khas Banyumas, dengan sambal kecap rawit.',
                [['Sambal Kecap Ekstra', 2000]]),
            $m('kudapan-snack', 'kudapan', 'Tahu Isi Pedas', 15000, 70, true, 4.4, 91,
                '2/28/Tahu_isi_goreng_plus_cabe_rawit.jpg/500px-Tahu_isi_goreng_plus_cabe_rawit.jpg',
                'Tahu goreng isi tauge, wortel, dan kol, disajikan dengan cabai rawit hijau segar.',
                [['Cabai Rawit Ekstra', 1000]]),

            // ---------- Minuman & Penutup ----------
            $m('minuman-dessert', 'minuman', 'Es Campur Bali', 22000, 50, false, 4.7, 176,
                'b/b9/Es_Campur_2.JPG/500px-Es_Campur_2.JPG',
                'Serutan es dengan cincau, kolang-kaling, nangka, alpukat, kelapa muda, sirup merah, dan susu kental manis.',
                [['Ekstra Alpukat', 6000], ['Ekstra Susu', 3000]]),
            $m('minuman-dessert', 'minuman', 'Es Cendol Gula Aren', 18000, 50, false, 4.6, 133,
                '8/86/Kampung_Paya_Jaras_Tengah%2C_Selangor_20250112_111330.jpg/500px-Kampung_Paya_Jaras_Tengah%2C_Selangor_20250112_111330.jpg',
                'Cendol hijau pandan dengan santan segar, gula aren cair, dan es serut.',
                [['Ekstra Gula Aren', 3000], ['Nangka', 4000]]),
            $m('minuman-dessert', 'minuman', 'Es Daluman', 15000, 50, false, 4.5, 64,
                'f/ff/GrassJellyBlocks.jpg/500px-GrassJellyBlocks.jpg',
                'Minuman tradisional Bali dari cincau hijau daun daluman, santan, dan gula aren. Segar dan menyejukkan.',
                [['Ekstra Santan', 3000]]),
            $m('minuman-dessert', 'minuman', 'Kopi Bali Tubruk', 15000, 80, false, 4.6, 221,
                'e/e8/Javanese_Kopi_Tubruk.jpg/500px-Javanese_Kopi_Tubruk.jpg',
                'Kopi robusta Bali Kintamani diseduh ala tubruk, pekat dan harum. Bisa panas atau dengan es.',
                [['Susu Kental Manis', 3000], ['Gula Aren', 3000]]),
            $m('minuman-dessert', 'minuman', 'Es Teh Manis', 8000, 100, false, 4.5, 512,
                '6/6b/ES_TEH_MANIS.jpg/500px-ES_TEH_MANIS.jpg',
                'Teh melati seduh dengan gula dan es batu. Teman setia semua hidangan pedas.',
                [['Perasan Lemon', 3000]]),
            $m('minuman-dessert', 'minuman', 'Wedang Jahe Sereh', 15000, 50, false, 4.5, 58,
                '1/1a/Ginger_tea.jpg/500px-Ginger_tea.jpg',
                'Minuman hangat jahe bakar, serai, dan gula batu. Menghangatkan badan selepas makan.',
                [['Madu', 4000]]),
            $m('minuman-dessert', 'kudapan', 'Dadar Gulung Unti', 16000, 40, false, 4.6, 72,
                '8/8c/Kue_dadar_gulung.JPG/500px-Kue_dadar_gulung.JPG',
                'Kue dadar pandan lembut digulung dengan isian unti kelapa gula merah. Penutup manis khas nusantara.',
                [['Es Krim Kelapa', 8000]]),
        ];
    }
}
