<?php
/**
 * ╔══════════════════════════════════════════════╗
 * ║  RUINS EXPLORER - Text RPG w/ Local AI       ║
 * ║  PHP Terminal Edition v1.0                   ║
 * ╚══════════════════════════════════════════════╝
 * 
 * SETUP: php -S localhost:8080 ruins_explorer.php
 * Or deploy to any PHP 7.4+ server (no extensions needed)
 * 
 * DATA: Stored in ruins_data/ folder (auto-created)
 */

session_start();
define('DATA_DIR', __DIR__ . '/ruins_data/');
define('WORLD_FILE', DATA_DIR . 'world.json');
define('PLAYER_FILE', DATA_DIR . 'player.json');
define('VERSION', '1.0.0');

// ═══════════════════════════════════════════════════
//  BOOTSTRAP
// ═══════════════════════════════════════════════════
if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);

// ═══════════════════════════════════════════════════
//  AI ENGINE - Local Deterministic AI
//  Generates world, items, prices, rarities
// ═══════════════════════════════════════════════════
class AIEngine {

    // Seed-based pseudo-random for reproducible results
    private static function seededRand(string $seed, int $min, int $max): int {
        $hash = crc32($seed . 'ruins_ai_v1');
        mt_srand(abs($hash));
        return mt_rand($min, $max);
    }

    private static function seededFloat(string $seed): float {
        $hash = crc32($seed . 'float_v1');
        mt_srand(abs($hash));
        return mt_rand(0, 10000) / 10000.0;
    }

    // ── WORLD GENERATOR ────────────────────────────
    public static function generateLocation(string $locationId, int $depth = 1, int $forcedSubCount = 0, string $forcedType = '', string $forcedName = ''): array {
        $types = [
            'abandoned_office'    => ['Gedung Kantor Terbengkalai', 'Reruntuhan perkantoran era lama, kertas berserakan, lemari besi berkarat'],
            'old_mansion'         => ['Rumah Tua Bangsawan', 'Kediaman mewah yang sunyi, debu tebal, bayangan berkeliaran'],
            'collapsed_warehouse' => ['Gudang Runtuh', 'Tumpukan peti kayu lapuk, bau apek, celah cahaya dari atap bolong'],
            'subway_ruins'        => ['Stasiun Bawah Tanah', 'Terowongan gelap, rel berkarat, suara tetesan air'],
            'ancient_temple'      => ['Kuil Kuno', 'Ukiran misterius, altar batu, aura aneh terasa di udara'],
            'dungeon_entrance'    => ['Pintu Masuk Dungeon', 'Tangga turun tak berujung, udara dingin mencekam'],
            'dungeon_chamber'     => ['Ruang Dungeon', 'Lorong batu purba, obor mati, tulisan tak dikenal di dinding'],
            'underground_lab'     => ['Laboratorium Bawah Tanah', 'Peralatan ilmiah rusak, cairan berwarna aneh, dokumen rahasia'],
            'forgotten_library'   => ['Perpustakaan Terlupakan', 'Rak buku tinggi menjulang, buku-buku usang, atlas kuno'],
            'cursed_crypt'        => ['Katakomba Terkutuk', 'Peti mati berjejer, simbol kutukan, suara bisikan samar'],
        ];

        $typeKeys = array_keys($types);
        $type = $forcedType && isset($types[$forcedType]) ? $forcedType : $typeKeys[self::seededRand($locationId . '_type', 0, count($typeKeys) - 1)];
        [$name, $desc] = $types[$type];
        if ($forcedName) $name = $forcedName;

        $subAreaCount = $forcedSubCount > 0 ? $forcedSubCount : self::seededRand($locationId . '_sub', 2, 5);
        $subAreas = self::generateSubAreas($locationId, $type, $subAreaCount, $depth);

        // Danger level scales with depth
        $dangerBase = min(10, $depth + self::seededRand($locationId . '_danger', 0, 3));

        return [
            'id'          => $locationId,
            'type'        => $type,
            'name'        => $name,
            'description' => $desc,
            'depth'       => $depth,
            'danger'      => $dangerBase,
            'sub_areas'   => $subAreas,
            'discovered'  => time(),
            'visited'     => 0,
            'is_special'  => ($forcedName !== ''),
            'loot_pool'   => self::generateLootPool($locationId, $type, $depth, ($forcedName !== '')),
        ];
    }

    private static function generateSubAreas(string $parentId, string $locType, int $count, int $depth): array {
        $subAreaTemplates = [
            'abandoned_office'    => ['Ruang Rapat', 'Arsip Dokumen', 'Ruang Server Lama', 'Toilet Lantai 3', 'Atap Gedung', 'Ruang Direktur'],
            'old_mansion'         => ['Kamar Tidur Utama', 'Ruang Bawah Tanah', 'Perpustakaan Pribadi', 'Dapur Tua', 'Loteng Tersembunyi', 'Ruang Penyimpanan'],
            'collapsed_warehouse' => ['Area Peti Tua', 'Kantor Mandor', 'Gudang Rahasia', 'Ruang Generator', 'Loading Dock'],
            'subway_ruins'        => ['Peron Utama', 'Ruang Kontrol', 'Terowongan Cabang', 'Loker Pegawai', 'Ruang Pompa'],
            'ancient_temple'      => ['Ruang Altar', 'Lorong Tersembunyi', 'Ruang Persembahan', 'Cela Rahasia', 'Puncak Menara'],
            'dungeon_entrance'    => ['Koridor Pertama', 'Ruang Jebakan', 'Bilik Penjaga', 'Lorong Gelap', 'Persimpangan'],
            'dungeon_chamber'     => ['Ruang Harta', 'Sel Tahanan', 'Ruang Ritual', 'Lorong Bawah', 'Kamar Bos'],
            'underground_lab'     => ['Ruang Eksperimen', 'Server Farm', 'Bilik Isolasi', 'Ruang Senjata', 'Gudang Specimen'],
            'forgotten_library'   => ['Bagian Buku Terlarang', 'Ruang Naskah Kuno', 'Arsip Pribadi', 'Ruang Meditasi', 'Koleksi Peta'],
            'cursed_crypt'        => ['Ruang Sarkofagus', 'Lorong Kutukan', 'Altar Gelap', 'Ruang Jiwa', 'Pintu Gaib'],
        ];

        $templates = $subAreaTemplates[$locType] ?? ['Ruang Gelap', 'Lorong Misterius', 'Area Tersembunyi'];
        $result = [];

        for ($i = 0; $i < $count; $i++) {
            $idx = self::seededRand($parentId . '_sub' . $i, 0, count($templates) - 1);
            $name = $templates[$idx];
            $result[] = [
                'id'          => $parentId . '_s' . $i,
                'name'        => $name,
                'danger'      => min(10, $depth + self::seededRand($parentId . '_sdanger' . $i, 0, 2)),
                'explored'    => false,
                'loot_found'  => [],
            ];
        }
        return $result;
    }

    // ── LOOT POOL GENERATOR ────────────────────────
    public static function generateLootPool(string $seed, string $locType, int $depth, bool $isSpecial = false): array {
        $pool = [];
        $count = self::seededRand($seed . '_lootcount', 3, 8);

        // If special and AI exists, try generating unique items via AI
        $player = PlayerManager::loadPlayer();
        $aiConfig = $player['ai_config'] ?? null;
        if ($isSpecial && $aiConfig && !empty($aiConfig['url'])) {
             $prompt = "Hasilkan {$count} item unik yang mungkin ditemukan di {$locType} dengan tingkat kedalaman {$depth}.
Berikan respon JSON ARRAY object: [{\"name\": \"...\", \"desc\": \"...\", \"rarity\": \"(common|uncommon|rare|epic|legendary)\"}, ...]";
             $resp = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
             $aiItems = json_decode($resp, true);
             if (json_last_error() === JSON_ERROR_NONE && is_array($aiItems)) {
                 foreach ($aiItems as $j => $aiItem) {
                     $rarity = $aiItem['rarity'] ?? 'rare';
                     $basePrice = self::calculateBasePrice($rarity, $depth);
                     $pool[] = [
                         'id' => $seed . '_ai_' . $j,
                         'name' => $aiItem['name'] ?? 'Benda Misterius',
                         'description' => $aiItem['desc'] ?? 'Sulit didefinisikan.',
                         'category' => 'Special',
                         'rarity' => $rarity,
                         'base_price' => (int)($basePrice * (0.9 + (rand(0,20)/100))),
                         'weight' => rand(1, 5),
                         'condition' => self::getCondition($seed . '_ai_cond_' . $j, $depth),
                         'quantity' => 1
                     ];
                 }
                 return $pool;
             }
        }

        for ($i = 0; $i < $count; $i++) {
            $item = self::generateItem($seed . '_item' . $i, $locType, $depth);
            $pool[] = $item;
        }
        return $pool;
    }

    // ── ITEM GENERATOR ────────────────────────────
    public static function generateItem(string $seed, string $locType = 'generic', int $depth = 1): array {
        // Rarity weights based on depth (deeper = more rare chance)
        $rarityRoll = self::seededFloat($seed . '_rarity');
        $depthBonus = $depth * 0.02;

        if ($rarityRoll < max(0.01, 0.005 + $depthBonus))      $rarity = 'legendary';
        elseif ($rarityRoll < max(0.05, 0.03 + $depthBonus))   $rarity = 'epic';
        elseif ($rarityRoll < max(0.15, 0.10 + $depthBonus))   $rarity = 'rare';
        elseif ($rarityRoll < max(0.40, 0.35 + $depthBonus))   $rarity = 'uncommon';
        else                                                      $rarity = 'common';

        $categories = self::getItemCategories($locType);
        $catIdx = self::seededRand($seed . '_cat', 0, count($categories) - 1);
        $category = $categories[$catIdx];

        $items = self::getItemsByCategory($category, $rarity);
        $itemIdx = self::seededRand($seed . '_item', 0, count($items) - 1);
        $itemData = $items[$itemIdx];

        $basePrice = self::calculateBasePrice($rarity, $depth);
        $priceVariance = self::seededFloat($seed . '_price');
        $price = (int)($basePrice * (0.8 + $priceVariance * 0.4));

        return [
            'id'          => $seed,
            'name'        => $itemData['name'],
            'description' => $itemData['desc'],
            'category'    => $category,
            'rarity'      => $rarity,
            'base_price'  => $price,
            'weight'      => self::seededRand($seed . '_w', 1, 5),
            'condition'   => self::getCondition($seed . '_cond', $depth),
            'quantity'    => 1,
        ];
    }

    private static function getItemCategories(string $locType): array {
        $map = [
            'abandoned_office'    => ['document', 'electronic', 'furniture', 'misc'],
            'old_mansion'         => ['antique', 'jewelry', 'painting', 'document', 'misc'],
            'collapsed_warehouse' => ['tool', 'supply', 'container', 'misc'],
            'subway_ruins'        => ['electronic', 'tool', 'currency', 'misc'],
            'ancient_temple'      => ['artifact', 'jewelry', 'relic', 'crystal', 'misc'],
            'dungeon_entrance'    => ['weapon', 'armor', 'misc', 'crystal'],
            'dungeon_chamber'     => ['artifact', 'weapon', 'armor', 'relic', 'crystal'],
            'underground_lab'     => ['electronic', 'document', 'chemical', 'weapon', 'misc'],
            'forgotten_library'   => ['document', 'artifact', 'relic', 'misc'],
            'cursed_crypt'        => ['relic', 'jewelry', 'artifact', 'crystal', 'misc'],
        ];
        return $map[$locType] ?? ['misc', 'document', 'tool'];
    }

    private static function getItemsByCategory(string $cat, string $rarity): array {
        $items = [
            'document' => [
                'common'   => [
                    ['name' => 'Memo Kantor Usang', 'desc' => 'Memo internal perusahaan, tinta sudah pudar'],
                    ['name' => 'Koran Lama', 'desc' => 'Koran dekade lalu, berita sudah tak relevan'],
                    ['name' => 'Buku Harian Kosong', 'desc' => 'Buku harian yang hampir tak terisi'],
                ],
                'uncommon' => [
                    ['name' => 'Peta Bangunan Asli', 'desc' => 'Blueprint gedung ini, mungkin ada ruang tersembunyi'],
                    ['name' => 'Laporan Rahasia', 'desc' => 'Dokumen bertanda CONFIDENTIAL, isinya mengejutkan'],
                ],
                'rare'     => [
                    ['name' => 'Kontrak Perjanjian Kuno', 'desc' => 'Kontrak dengan tanda tangan misterius, tinta merah'],
                    ['name' => 'Manuskrip Tua', 'desc' => 'Tulisan tangan rapi dalam bahasa kuno'],
                ],
                'epic'     => [['name' => 'Kitab Kode Rahasia', 'desc' => 'Buku sandi dengan simbol tak dikenal, sangat langka']],
                'legendary'=> [['name' => 'Gulungan Ramalan', 'desc' => 'Nubuatan kuno yang terlupakan, isinya menakutkan']],
            ],
            'antique'  => [
                'common'   => [
                    ['name' => 'Jam Meja Rusak', 'desc' => 'Jam perunggu tua yang sudah mati'],
                    ['name' => 'Vas Keramik Retak', 'desc' => 'Vas cantik namun retak, masih punya nilai'],
                ],
                'uncommon' => [
                    ['name' => 'Cermin Bingkai Ukir', 'desc' => 'Cermin besar dengan bingkai ukiran kayu mahoni'],
                    ['name' => 'Patung Gading Kecil', 'desc' => 'Figurin gading berbentuk kuda, halus ukirannya'],
                ],
                'rare'     => [
                    ['name' => 'Gramofon Antik', 'desc' => 'Gramofon emas era 1920an, masih bisa diputar'],
                    ['name' => 'Teleskop Astronomi', 'desc' => 'Teleskop tembaga berukir, sangat presisi'],
                ],
                'epic'     => [['name' => 'Jam Tangan Kaisar', 'desc' => 'Jam saku bergravir mahkota, batu ruby di tutupnya']],
                'legendary'=> [['name' => 'Kotak Musik Gaib', 'desc' => 'Kotak musik yang berputar sendiri, melodi tak dikenal']],
            ],
            'jewelry'  => [
                'common'   => [
                    ['name' => 'Bros Perak Kusam', 'desc' => 'Bros berbentuk bunga, perak teroksidasi'],
                    ['name' => 'Cincin Besi Sederhana', 'desc' => 'Cincin polos tanpa ornamen'],
                ],
                'uncommon' => [
                    ['name' => 'Gelang Tembaga Ukir', 'desc' => 'Gelang dengan motif sulur tembaga'],
                    ['name' => 'Kalung Manik Batu', 'desc' => 'Untaian manik batu alam berwarna-warni'],
                ],
                'rare'     => [
                    ['name' => 'Cincin Batu Zamrud', 'desc' => 'Cincin emas dengan zamrud hijau asli'],
                    ['name' => 'Anting Berlian Kecil', 'desc' => 'Sepasang anting emas berlian, era Victorian'],
                ],
                'epic'     => [['name' => 'Mahkota Perak Kuno', 'desc' => 'Mahkota tipis berukir rune, batu permata merah di tengah']],
                'legendary'=> [['name' => 'Cincin Perjanjian Abadi', 'desc' => 'Cincin mithril dengan batu yang berpendar sendiri, legenda menyebutnya pemberi nasib']],
            ],
            'artifact' => [
                'common'   => [
                    ['name' => 'Koin Kuno Teroksidasi', 'desc' => 'Koin era tak dikenal, gambar sudah kabur'],
                    ['name' => 'Fragmen Keramik', 'desc' => 'Pecahan gerabah bergambar, mungkin dari guci penting'],
                ],
                'uncommon' => [
                    ['name' => 'Idol Tanah Liat', 'desc' => 'Figur dewa kecil dari tanah liat bakar'],
                    ['name' => 'Tablet Batu Bertulisan', 'desc' => 'Lempengan batu dengan tulisan hieroglif'],
                ],
                'rare'     => [
                    ['name' => 'Topeng Perunggu Ritual', 'desc' => 'Topeng ritual bergambar roh, energi aneh memancar'],
                    ['name' => 'Bejana Emas Kecil', 'desc' => 'Cawan emas dengan simbol pemujaan'],
                ],
                'epic'     => [['name' => 'Orb Kristal Kuno', 'desc' => 'Bola kristal yang menampilkan bayangan masa lalu']],
                'legendary'=> [['name' => 'Artefak Penciptaan', 'desc' => 'Objek yang tak terdefinisi tapi terasa sangat tua dan berkuasa']],
            ],
            'crystal'  => [
                'common'   => [['name' => 'Kristal Bening Kecil', 'desc' => 'Kristal quartz biasa']],
                'uncommon' => [['name' => 'Kristal Ungu', 'desc' => 'Amethyst kasar, berpendar lemah']],
                'rare'     => [['name' => 'Kristal Resonansi', 'desc' => 'Bergetar saat dipegang, frekuensi tak normal']],
                'epic'     => [['name' => 'Kristal Jiwa Terkurung', 'desc' => 'Bayangan muncul di dalamnya saat gelap']],
                'legendary'=> [['name' => 'Inti Kristal Primordial', 'desc' => 'Kristal tertua, katanya terbentuk sebelum dunia ada']],
            ],
            'weapon'   => [
                'common'   => [
                    ['name' => 'Belati Berkarat', 'desc' => 'Pisau kecil, masih tajam jika diasah'],
                    ['name' => 'Tongkat Kayu Keras', 'desc' => 'Tongkat dari kayu jenis tak dikenal'],
                ],
                'uncommon' => [
                    ['name' => 'Pedang Pendek Retak', 'desc' => 'Shortsword dengan retakan di bilah, masih bisa dipakai'],
                    ['name' => 'Kapak Besi Kuno', 'desc' => 'Kapak berukir dengan pegangan kulit'],
                ],
                'rare'     => [
                    ['name' => 'Pedang Rune Kuno', 'desc' => 'Bilah baja dengan ukiran rune, sedikit bercahaya'],
                    ['name' => 'Busur Elfin', 'desc' => 'Busur langka dari kayu yang tak ada di dunia ini'],
                ],
                'epic'     => [['name' => 'Tombak Petir', 'desc' => 'Tombak yang tersengat listrik saat diangkat']],
                'legendary'=> [['name' => 'Pedang Kegelapan Abadi', 'desc' => 'Bilah hitam pekat, menghisap cahaya di sekitarnya']],
            ],
            'armor'    => [
                'common'   => [
                    ['name' => 'Syal Kulit Tebal', 'desc' => 'Syal dari kulit binatang, cukup melindungi'],
                ],
                'uncommon' => [
                    ['name' => 'Sabuk Pejuang', 'desc' => 'Sabuk logam dengan kantung tersembunyi'],
                    ['name' => 'Helm Besi Penyok', 'desc' => 'Helm dengan penyok tanda pertempuran dulu'],
                ],
                'rare'     => [
                    ['name' => 'Baju Rantai Kuno', 'desc' => 'Chainmail berkarat tapi masih solid'],
                ],
                'epic'     => [['name' => 'Jubah Pelindung Mistik', 'desc' => 'Jubah yang terasa dingin namun tak tembus senjata biasa']],
                'legendary'=> [['name' => 'Baju Zirah Sang Penjelajah', 'desc' => 'Armor legenda yang pernah melindungi petualang terkuat']],
            ],
            'electronic' => [
                'common'   => [
                    ['name' => 'Hard Drive Lama', 'desc' => 'HDD usang, mungkin masih ada data di dalamnya'],
                    ['name' => 'Telepon Jadul', 'desc' => 'Handphone era 2000an, baterai mati'],
                ],
                'uncommon' => [
                    ['name' => 'Laptop Rusak', 'desc' => 'Laptop dengan layar retak, mungkin bisa diperbaiki'],
                    ['name' => 'Walkie Talkie Militer', 'desc' => 'Radio komunikasi frekuensi tinggi, masih berfungsi'],
                ],
                'rare'     => [
                    ['name' => 'Perangkat Enkripsi', 'desc' => 'Alat kriptografi militer yang sangat langka'],
                ],
                'epic'     => [['name' => 'Prosesor Quantum Kecil', 'desc' => 'Chip komputasi quantum eksperimental, tak ternilai']],
                'legendary'=> [['name' => 'AI Core Rusak', 'desc' => 'Inti kecerdasan buatan dari proyek rahasia, masih aktif samar-samar']],
            ],
            'tool'     => [
                'common'   => [
                    ['name' => 'Kunci Pas Tua', 'desc' => 'Kunci pas besi, masih bisa dipakai'],
                    ['name' => 'Sekop Kecil', 'desc' => 'Sekop tangan untuk menggali puing'],
                ],
                'uncommon' => [
                    ['name' => 'Detektor Logam Analog', 'desc' => 'Detektor logam lawas, masih sensitif'],
                ],
                'rare'     => [['name' => 'Alat Pembuka Brankas', 'desc' => 'Set khusus pembuka kunci profesional']],
                'epic'     => [['name' => 'Peta Resonansi Tanah', 'desc' => 'Alat scan tanah canggih, bisa deteksi rongga tersembunyi']],
                'legendary'=> [['name' => 'Kompas Dimensi', 'desc' => 'Kompas yang menunjuk ke "sesuatu" bukan utara']],
            ],
            'chemical' => [
                'common'   => [['name' => 'Vial Cairan Tak Dikenal', 'desc' => 'Zat berwarna dalam vial kaca']],
                'uncommon' => [['name' => 'Formula Reaksi Khusus', 'desc' => 'Rumus eksperimen tertulis di kertas kuat']],
                'rare'     => [['name' => 'Serum Eksperimental', 'desc' => 'Cairan merah dalam ampul tertutup rapat']],
                'epic'     => [['name' => 'Katalis Transmutasi', 'desc' => 'Zat yang bisa mengubah material biasa menjadi logam mulia']],
                'legendary'=> [['name' => 'Eliksir Abadi', 'desc' => 'Cairan bercahaya, ceritanya bisa menghentikan waktu untuk sesaat']],
            ],
            'misc'     => [
                'common'   => [
                    ['name' => 'Kancing Baju Kuno', 'desc' => 'Kancing dari material tak biasa'],
                    ['name' => 'Tulang Tak Dikenal', 'desc' => 'Tulang kecil, dari makhluk apa?'],
                    ['name' => 'Botol Kosong Berdebu', 'desc' => 'Botol kaca tua dengan sisa cairan mengering'],
                ],
                'uncommon' => [
                    ['name' => 'Peta Rute Tak Dikenal', 'desc' => 'Peta dengan rute menuju tempat yang tidak ada di peta resmi'],
                    ['name' => 'Kunci Berkarat', 'desc' => 'Kunci besar, tapi untuk apa?'],
                ],
                'rare'     => [
                    ['name' => 'Batu Penanda Wilayah', 'desc' => 'Batu dengan simbol penanda yang sudah tidak ada di peta'],
                ],
                'epic'     => [['name' => 'Fragmen Cermin Tak Wajar', 'desc' => 'Pecahan cermin yang menampilkan wajah berbeda']],
                'legendary'=> [['name' => 'Objek Tanpa Nama', 'desc' => 'Sesuatu yang tidak bisa dideskripsikan, namun terasa sangat penting']],
            ],
            'supply'   => [
                'common'   => [
                    ['name' => 'Makanan Kaleng Kadaluarsa', 'desc' => 'Kaleng makanan lama, entah masih bisa dimakan'],
                    ['name' => 'Tali Plastik Tebal', 'desc' => 'Tali plastik sepuluh meter, masih kuat'],
                ],
                'uncommon' => [
                    ['name' => 'Kit Medis Darurat', 'desc' => 'Kotak P3K lengkap, agak kadaluarsa'],
                ],
                'rare'     => [['name' => 'Baterai Khusus Militer', 'desc' => 'Baterai tahan lama untuk peralatan khusus']],
                'epic'     => [['name' => 'Ransel Anti Gravitasi', 'desc' => 'Ransel yang terasa ringan tidak peduli isinya']],
                'legendary'=> [['name' => 'Kantong Tak Terbatas', 'desc' => 'Kantong ajaib yang muat apa saja tanpa berat tambahan']],
            ],
            'relic'    => [
                'common'   => [['name' => 'Amulet Kayu Lapuk', 'desc' => 'Jimat kayu kuno yang sudah rapuh']],
                'uncommon' => [['name' => 'Jimat Perlindungan', 'desc' => 'Amulet logam dengan ukiran perlindungan']],
                'rare'     => [['name' => 'Totum Tulang', 'desc' => 'Patung kecil dari tulang dengan kekuatan gaib']],
                'epic'     => [['name' => 'Relik Pertempuran Besar', 'desc' => 'Sisa dari pertempuran legenda, masih mengandung energi']],
                'legendary'=> [['name' => 'Fragmen Dewa Terlupakan', 'desc' => 'Potongan tubuh dewa yang telah mati ribuan tahun lalu']],
            ],
            'currency' => [
                'common'   => [['name' => 'Koin Tembaga Kuno', 'desc' => 'Koin tembaga era lama']],
                'uncommon' => [['name' => 'Koin Perak Langka', 'desc' => 'Koin perak dengan gambar penguasa kuno']],
                'rare'     => [['name' => 'Koin Emas Kuno', 'desc' => 'Koin emas murni, kemurnian tak tertandingi']],
                'epic'     => [['name' => 'Koin Mithril', 'desc' => 'Koin dari logam mithril langka, hanya dibuat oleh pandai besi terbaik']],
                'legendary'=> [['name' => 'Koin Dewa', 'desc' => 'Koin yang dipercaya dibuat langsung oleh tangan dewa']],
            ],
            'painting' => [
                'common'   => [['name' => 'Lukisan Potret Kusam', 'desc' => 'Potret seseorang yang sudah tidak dikenal, cat mengelupas']],
                'uncommon' => [['name' => 'Lukisan Pemandangan Kuno', 'desc' => 'Lanskap indah dari era kolonial, cukup utuh']],
                'rare'     => [['name' => 'Lukisan Allegoris', 'desc' => 'Lukisan dengan makna tersembunyi, penuh simbol']],
                'epic'     => [['name' => 'Lukisan Sang Maestro', 'desc' => 'Karya agung seniman besar yang karya-karyanya dikira musnah']],
                'legendary'=> [['name' => 'Lukisan Dunia Paralel', 'desc' => 'Lukisan yang gambarnya berubah tergantung siapa yang melihat']],
            ],
        ];

        $cat_items = $items[$cat] ?? $items['misc'];
        return $cat_items[$rarity] ?? $cat_items['common'] ?? [['name' => 'Benda Misterius', 'desc' => 'Sesuatu yang tidak bisa diidentifikasi']];
    }

    private static function calculateBasePrice(string $rarity, int $depth): int {
        $base = [
            'common'    => 10,
            'uncommon'  => 50,
            'rare'      => 200,
            'epic'      => 1000,
            'legendary' => 5000,
        ];
        $depthMultiplier = 1 + ($depth - 1) * 0.15;
        return (int)(($base[$rarity] ?? 10) * $depthMultiplier);
    }

    private static function getCondition(string $seed, int $depth): string {
        $roll = self::seededFloat($seed);
        if ($roll < 0.1)       return 'sempurna';
        elseif ($roll < 0.3)   return 'baik';
        elseif ($roll < 0.6)   return 'cukup';
        elseif ($roll < 0.85)  return 'rusak ringan';
        else                   return 'rusak parah';
    }

    // ── MERCHANT AI ───────────────────────────────
    public static function merchantEvaluate(array $item, string $sessionSeed): array {
        $rarityMult = [
            'common'    => 0.3,
            'uncommon'  => 0.4,
            'rare'      => 0.55,
            'epic'      => 0.65,
            'legendary' => 0.75,
        ];

        $conditionMult = [
            'sempurna'     => 1.0,
            'baik'         => 0.85,
            'cukup'        => 0.65,
            'rusak ringan' => 0.45,
            'rusak parah'  => 0.25,
        ];

        $mood = self::seededFloat($sessionSeed . $item['id'] . '_mood');
        $moodMult = 0.7 + ($mood * 0.6); // 0.7 - 1.3

        $baseOffer = $item['base_price']
            * ($rarityMult[$item['rarity']] ?? 0.3)
            * ($conditionMult[$item['condition']] ?? 0.5)
            * $moodMult;

        $offer = max(1, (int)$baseOffer);

        // Merchant personality based on mood
        if ($mood < 0.25) {
            $mood_label = 'pelit';
            $comment = self::getMerchantComment($item, 'pelit');
        } elseif ($mood < 0.5) {
            $mood_label = 'biasa';
            $comment = self::getMerchantComment($item, 'biasa');
        } elseif ($mood < 0.75) {
            $mood_label = 'ramah';
            $comment = self::getMerchantComment($item, 'ramah');
        } else {
            $mood_label = 'royal';
            $comment = self::getMerchantComment($item, 'royal');
        }

        return [
            'offer'      => $offer,
            'mood'       => $mood_label,
            'comment'    => $comment,
            'negotiable' => ($mood > 0.4),
        ];
    }

    private static function getMerchantComment(array $item, string $mood): string {
        $rarity = $item['rarity'];
        $name   = $item['name'];

        $comments = [
            'pelit' => [
                'legendary' => "Hmm... *mengamati {$name} dengan skeptis* ...Kondisinya meragukan. Aku tawar segini saja, take it or leave it.",
                'epic'      => "*mencibir* Banyak orang jual barang seperti ini. Tidak istimewa-istimewa amat.",
                'rare'      => "Aku tidak yakin ini asli. Penawaran ini sudah sangat murah hati dari pihakku.",
                'uncommon'  => "Pasar sedang lesu. Aku tidak bisa lebih dari ini.",
                'common'    => "Barang remeh. Aku beli hanya karena kasihan.",
            ],
            'biasa' => [
                'legendary' => "*mengangguk pelan* ...{$name} ya. Langka memang. Segini harga wajarnya.",
                'epic'      => "Cukup bagus. Aku berikan harga standar untuk ini.",
                'rare'      => "Barang yang menarik. Penawaran ini cukup adil.",
                'uncommon'  => "Barang layak. Segini saja.",
                'common'    => "Oke. Aku beli.",
            ],
            'ramah' => [
                'legendary' => "*mata berbinar* Oh! {$name}! Sudah lama aku mencari ini. Ini penawaran terbaikku!",
                'epic'      => "Wah, bagus sekali! Kamu beruntung hari ini, aku sedang butuh barang seperti ini.",
                'rare'      => "Menarik sekali! Aku berikan harga yang lebih dari cukup untukmu.",
                'uncommon'  => "Lumayan bagus. Aku tambah sedikit dari harga biasa.",
                'common'    => "Aku butuh ini. Kubayar lebih dari biasanya.",
            ],
            'royal' => [
                'legendary' => "*berdiri dan membungkuk* Tuan/Nyonya! Ini adalah {$name} ASLI?! Ambil semua emas yang kupunya!",
                'epic'      => "LUAR BIASA! Ini salah satu dari jenis terbaik! Aku bayar premium!",
                'rare'      => "Ini hari keberuntunganku! Dan keberuntunganmu juga — aku bayar tinggi hari ini!",
                'uncommon'  => "Bagus sekali! Aku dalam mood dermawan hari ini. Ambil saja!",
                'common'    => "Ha! Kamu beruntung bertemu aku hari ini. Bayaran lebih!",
            ],
        ];

        return $comments[$mood][$rarity] ?? $comments[$mood]['common'] ?? "Hmm, {$name}... segini saja.";
    }

    // ── EXPLORATION NARRATIVE ─────────────────────
    public static function generateNarrative(array $location, array $subArea, array $foundItems): string {
        $danger = $subArea['danger'];
        
        // Use AI if special location
        if (!empty($location['is_special'])) {
            $player = PlayerManager::loadPlayer();
            $aiConfig = $player['ai_config'] ?? null;
            if ($aiConfig && !empty($aiConfig['url'])) {
                $itemNames = array_map(fn($it) => $it['name'], $foundItems);
                $prompt = "Buat narasi pendek atmosferik (max 3 kalimat) saat pemain memasuki {$subArea['name']} di dalam {$location['name']} ({$location['description']}).
Bahaya level: {$danger}/10. 
Item ditemukan: " . implode(", ", $itemNames) . ".
Bahasa Indonesia, gaya terminal RPG.";
                $narrative = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
                if ($narrative) {
                    if (count($foundItems) > 0) {
                        $narrative .= "\n\nKamu menemukan: " . implode(", ", $itemNames);
                    }
                    return $narrative;
                }
            }
        }

        $templates = [
            "Kamu memasuki {$subArea['name']} dengan hati-hati. Debu tebal mengapung di udara dingin.",
            "Langkah kakimu bergema di {$subArea['name']}. Semakin dalam, semakin terasa ada yang mengawasi.",
            "Di {$subArea['name']}, waktu seakan berhenti. Bayangan lama terasa masih berkeliaran di sini.",
            "Kamu merunduk melewati puing-puing menuju {$subArea['name']}. Bau tanah basah dan logam berkarat.",
            "Dengan lampu penerangmu yang redup, {$subArea['name']} terbuka di depanmu. Menakjubkan sekaligus mengerikan.",
        ];
        $idx = array_rand($templates);
        $narrative = $templates[$idx];

        if ($danger >= 7) {
            $narrative .= " Bahaya terasa di mana-mana — ini tempat yang sangat berbahaya.";
        } elseif ($danger >= 4) {
            $narrative .= " Kewaspadaan penuh diperlukan di sini.";
        }

        if (count($foundItems) > 0) {
            $narrative .= "\n\nSetelah menggali puing dan memeriksa setiap sudut, kamu menemukan " . count($foundItems) . " item.";
        } else {
            $narrative .= "\n\nMeski sudah mencari ke setiap sudut, area ini kosong. Entah sudah dirampok lebih dulu, atau memang tak ada yang tertinggal.";
        }

        return $narrative;
    }
}

// ═══════════════════════════════════════════════════
//  WORLD MANAGER - Load / Save / Manage Game World
// ═══════════════════════════════════════════════════
class WorldManager {
    private static function loadWorld(): array {
        if (file_exists(WORLD_FILE)) {
            return json_decode(file_get_contents(WORLD_FILE), true) ?? [];
        }
        return ['locations' => [], 'generated_at' => time()];
    }

    private static function saveWorld(array $world): void {
        file_put_contents(WORLD_FILE, json_encode($world, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function getOrCreateLocation(string $locationId = null, int $depth = 1): array {
        $world = self::loadWorld();

        if ($locationId && isset($world['locations'][$locationId])) {
            return $world['locations'][$locationId];
        }

        // Generate new location
        $newId = $locationId ?? 'loc_' . uniqid();
        $location = AIEngine::generateLocation($newId, $depth);
        $world['locations'][$newId] = $location;
        self::saveWorld($world);
        return $location;
    }

    public static function getAvailableLocations(int $count = 8): array {
        $world = self::loadWorld();
        $existing = array_values($world['locations'] ?? []);
        
        // Generate 3 new 'rumors' every time
        $newLocs = [];
        for ($i = 0; $i < 3; $i++) {
            $depth = rand(1, 6);
            $tmpId = 'rumor_' . substr(md5(uniqid()), 0, 8);
            $newLocs[] = AIEngine::generateLocation($tmpId, $depth);
        }

        return array_merge($existing, $newLocs);
    }

    public static function exploreSubArea(string $locationId, int $subAreaIdx): array {
        $world = self::loadWorld();

        if (!isset($world['locations'][$locationId])) {
            return ['error' => 'Lokasi tidak ditemukan'];
        }

        $location = &$world['locations'][$locationId];

        if (!isset($location['sub_areas'][$subAreaIdx])) {
            return ['error' => 'Area tidak ditemukan'];
        }

        $subArea = &$location['sub_areas'][$subAreaIdx];

        // Pick random items from loot pool
        $lootPool = $location['loot_pool'] ?? [];
        $foundItems = [];

        if (!empty($lootPool) && !$subArea['explored']) {
            $itemLimit = min(3, count($lootPool));
            $itemCount = rand(0, $itemLimit);
            
            if ($itemCount > 0) {
                $pickedIdxs = array_rand($lootPool, $itemCount);
                if (!is_array($pickedIdxs)) $pickedIdxs = [$pickedIdxs];
                foreach ($pickedIdxs as $idx) {
                    if (isset($lootPool[$idx])) {
                        $foundItems[] = $lootPool[$idx];
                        // Remove from pool so won't be found again easily
                        unset($location['loot_pool'][$idx]);
                    }
                }
                $location['loot_pool'] = array_values($location['loot_pool']);
            }
        }

        $subArea['explored'] = true;
        $subArea['loot_found'] = $foundItems;
        $location['visited'] = ($location['visited'] ?? 0) + 1;

        self::saveWorld($world);

        return [
            'narrative' => AIEngine::generateNarrative($location, $subArea, $foundItems),
            'items'     => $foundItems,
            'subArea'   => $subArea,
            'location'  => $location,
        ];
    }

    public static function saveLocationToWorld(array $location): void {
        $world = self::loadWorld();
        $world['locations'][$location['id']] = $location;
        self::saveWorld($world);
    }

    public static function addPurchasedMaps(array $mapData): void {
        $world = self::loadWorld();
        // Generate 5 locations for this map
        for ($i = 0; $i < 5; $i++) {
            $depth    = (int)($mapData['depth'] ?? 5);
            $subCount = (int)($mapData['sub_count'] ?? 5);
            $type     = $mapData['type'] ?? 'ancient_temple';
            $locId    = 'purchased_' . uniqid() . '_' . $i;
            
            $locationName = $mapData['name'] . " // " . (['Area Terlarang', 'Zonasi Merah', 'Sektor ' . rand(10,99), 'Pusat Runtuhan', 'Batas Luar'][$i] ?? 'Sektor ' . $i);

            $location = AIEngine::generateLocation($locId, rand(max(1, $depth - 2), $depth + 2), $subCount, $type, $locationName);
            $world['locations'][$locId] = $location;
        }
        self::saveWorld($world);
    }
}

// ═══════════════════════════════════════════════════
//  PLAYER MANAGER
// ═══════════════════════════════════════════════════
class PlayerManager {
    public static function loadPlayer(): array {
        if (file_exists(PLAYER_FILE)) {
            return json_decode(file_get_contents(PLAYER_FILE), true) ?? self::newPlayer();
        }
        return self::newPlayer();
    }

    private static function newPlayer(): array {
        return [
            'name'       => 'Penjelajah',
            'gold'       => 100,
            'level'      => 1,
            'xp'         => 0,
            'inventory'  => [],
            'stats'      => ['explored' => 0, 'items_found' => 0, 'gold_earned' => 0],
            'created_at' => time(),
        ];
    }

    public static function savePlayer(array $player): void {
        file_put_contents(PLAYER_FILE, json_encode($player, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function addToInventory(array &$player, array $items): void {
        foreach ($items as $item) {
            $player['inventory'][] = $item;
            $player['stats']['items_found']++;
        }
        $player['stats']['explored']++;
        self::addXP($player, count($items) * 5 + 10);
    }

    public static function addXP(array &$player, int $xp): void {
        $player['xp'] += $xp;
        $xpNeeded = $player['level'] * 100;
        if ($player['xp'] >= $xpNeeded) {
            $player['level']++;
            $player['xp'] -= $xpNeeded;
        }
    }

    public static function sellItem(array &$player, int $inventoryIdx, int $offer): bool {
        if (!isset($player['inventory'][$inventoryIdx])) return false;
        $player['gold'] += $offer;
        $player['stats']['gold_earned'] += $offer;
        array_splice($player['inventory'], $inventoryIdx, 1);
        self::addXP($player, 5);
        return true;
    }

    public static function saveAIConfig(array &$player, string $url, string $model): void {
        $player['ai_config'] = [
            'url' => $url,
            'model' => $model,
            'updated_at' => time()
        ];
        self::savePlayer($player);
    }
}

// ═══════════════════════════════════════════════════
//  OLLAMA MANAGER
// ═══════════════════════════════════════════════════
class OllamaManager {
    public static $lastError = '';

    public static function fetchModels(string $url): array {
        self::$lastError = '';
        $response = false;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($httpCode !== 200) {
                self::$lastError = "HTTP Error: $httpCode " . ($err ?: '');
            }
        } elseif (ini_get('allow_url_fopen')) {
            $context = stream_context_create([
                'http' => ['timeout' => 5, 'ignore_errors' => true]
            ]);
            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                $err = error_get_last();
                self::$lastError = "Fopen Error: " . ($err['message'] ?? 'Unknown');
            }
        } else {
            self::$lastError = "CURL extension not installed and allow_url_fopen is disabled.";
            return [];
        }

        if ($response) {
            $data = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $data['models'] ?? [];
            }
            self::$lastError = "JSON Decode Error: " . json_last_error_msg();
        }
        
        return [];
    }

    public static function generateResponse(string $configUrl, string $model, string $prompt): string {
        $baseUrl = str_replace('/api/tags', '', $configUrl);
        if (substr($baseUrl, -1) !== '/') $baseUrl .= '/';
        $apiUrl = $baseUrl . 'api/generate';

        $payload = [
            'model' => $model,
            'prompt' => $prompt,
            'stream' => false,
            'options' => [
                'temperature' => 0.8,
                'num_predict' => 250
            ]
        ];

        $jsonPayload = json_encode($payload);

        if (function_exists('curl_init')) {
            $ch = curl_init($apiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            $response = curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => 'Content-Type: application/json',
                    'content' => $jsonPayload,
                    'timeout' => 20
                ]
            ]);
            $response = @file_get_contents($apiUrl, false, $context);
        }

        if ($response) {
            $data = json_decode($response, true);
            return $data['response'] ?? '';
        }
        return '';
    }
}

// ═══════════════════════════════════════════════════
//  GAME CONTROLLER - Handle Actions
// ═══════════════════════════════════════════════════
$action  = $_POST['action'] ?? $_GET['action'] ?? 'home';
$player  = PlayerManager::loadPlayer();
$output  = '';
$prompt  = '> ';

// ── Handle Actions ─────────────────────────────────
if ($action === 'set_name' && !empty($_POST['name'])) {
    $player['name'] = htmlspecialchars(trim($_POST['name']), ENT_QUOTES);
    PlayerManager::savePlayer($player);
    $output = "✓ Nama diset: {$player['name']}";
    $action = 'home';
}

if ($action === 'save_ai_config') {
    $url   = $_POST['ollama_url'] ?? '';
    $model = $_POST['ollama_model'] ?? '';
    if ($url && $model) {
        PlayerManager::saveAIConfig($player, $url, $model);
        $output = "✓ Konfigurasi AI disimpan: {$model}";
    }
    $action = 'ai_setup';
}

if ($action === 'explore_world') {
    $_SESSION['available_locs'] = WorldManager::getAvailableLocations(5);
    $action = 'show_world';
}

if ($action === 'enter_location' && isset($_POST['loc_idx'])) {
    $idx = (int)$_POST['loc_idx'];
    $locs = $_SESSION['available_locs'] ?? [];
    if (isset($locs[$idx])) {
        $loc = $locs[$idx];
        WorldManager::saveLocationToWorld($loc);
        $_SESSION['current_location'] = $loc;
        $action = 'show_location';
    }
}

if ($action === 'explore_area' && isset($_POST['area_idx'])) {
    $loc = $_SESSION['current_location'] ?? null;
    if ($loc) {
        $result = WorldManager::exploreSubArea($loc['id'], (int)$_POST['area_idx']);
        if (!isset($result['error'])) {
            PlayerManager::addToInventory($player, $result['items']);
            PlayerManager::savePlayer($player);
            $_SESSION['current_location'] = $result['location'];
            $_SESSION['last_explore'] = $result;
        }
    }
    $action = 'show_explore_result';
}

if ($action === 'shop') {
    $_SESSION['shop_seed'] = uniqid();
    unset($_SESSION['merchant_talk']); // Force refresh greeting
    
    // Generate AI Greeting if configured
    $aiConfig = $player['ai_config'] ?? null;
    if ($aiConfig && !empty($aiConfig['url']) && !empty($aiConfig['model'])) {
        $prompt = "Kamu adalah Zephyron, merchant yang sangat pelit dan suka mencibir di dunia post-apocalyptic. Pemain (" . $player['name'] . ") masuk ke tokomu. Berikan 1 kalimat salam pembuka yang pendek, sinis, meremehkan barang bawaan pemain, dan menunjukkan sifat pelitmu yang tidak mau rugi sedikitpun. Gunakan Bahasa Indonesia.";
        $aiGreeting = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
        if ($aiGreeting) {
            $_SESSION['merchant_talk'] = trim($aiGreeting, '" ');
        }
    }
    
    // Fallback greetings if AI fails or not configured
    if (!isset($_SESSION['merchant_talk'])) {
        $fallbacks = [
            "Hmph, " . $player['name'] . "... Sampah apa lagi yang kau bawa hari ini? Jangan harap aku bayar mahal.",
            "Cepat tunjukkan barangmu. Waktuku terlalu berharga untuk melihat rongsokan tidak berguna.",
            "Masuk saja. Tapi ingat, emas itu sulit dicari, tidak seperti nyawamu di reruntuhan.",
            "Kulihat kau membawa tumpukan debu lagi. Baiklah, kulihat seberapa tak bergunanya itu.",
            "Jangan buang-buang waktuku dengan tawaran konyol. Paham?"
        ];
        $_SESSION['merchant_talk'] = $fallbacks[array_rand($fallbacks)];
    }
}

if ($action === 'sell_item' && isset($_POST['inv_idx'])) {
    $idx = (int)$_POST['inv_idx'];
    $item = $player['inventory'][$idx] ?? null;
    if ($item) {
        $seed = $_SESSION['shop_seed'] ?? uniqid();
        $eval = AIEngine::merchantEvaluate($item, $seed);
        $_SESSION['pending_sale'] = [
            'idx' => $idx, 
            'item' => $item, 
            'eval' => $eval, 
            'negotiated' => false,
            'nego_turns' => 0,
            'original_offer' => $eval['offer']
        ];
    }
    $action = 'confirm_sale';
}

if ($action === 'confirm_sell' && isset($_SESSION['pending_sale'])) {
    $sale = $_SESSION['pending_sale'];
    // Final offer might have been changed by negotiation
    $offer = $sale['eval']['offer'];
    if (PlayerManager::sellItem($player, $sale['idx'], $offer)) {
        PlayerManager::savePlayer($player);
        $_SESSION['merchant_notif'] = "✓ Terjual: " . $sale['item']['name'] . " (+{$offer} gold)";
    }
    unset($_SESSION['pending_sale']);
    $action = 'shop';
}

if ($action === 'negotiate_offer' && isset($_SESSION['pending_sale'])) {
    $sale = &$_SESSION['pending_sale'];
    $playerOffer = (int)($_POST['player_offer'] ?? 0);
    $currentOffer = $sale['eval']['offer'];

    // If player offers less or equal to merchant's offer, merchant immediately accepts!
    if ($playerOffer > 0 && $playerOffer <= $currentOffer) {
        if (PlayerManager::sellItem($player, $sale['idx'], $playerOffer)) {
            PlayerManager::savePlayer($player);
            
            $aiConfig = $player['ai_config'] ?? null;
            $aiOutput = "";
            
            if ($aiConfig && !empty($aiConfig['url']) && !empty($aiConfig['model'])) {
                $prompt = "Kamu adalah Zephyron, merchant yang sangat pelit dan suka mencibir. Pemain baru saja menawar harga {$playerOffer} Gold untuk item {$sale['item']['name']}, padahal harga tawaranmu sebelumnya LEBIH TINGGI yaitu {$currentOffer} Gold. Kamu merasa sangat puas mendapat keuntungan lebih dari transaksi ini. Berikan 1 kalimat dialog pendek Bahasa Indonesia yang menunjukkan kepuasanmu menyambar tawaran rendah itu dengan nada sinis.";
                $aiOutput = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
            }

            if (!$aiOutput) {
                $closings = [
                    "Hah! Kau tawar lebih rendah dari hargaku? Tentu saja aku terima. Dasar pemain amatir.",
                    "Kesepakatan yang sangat menguntungkan... bagiku. Sini barang itu.",
                    "Tawaran yang bodoh, tapi aku menyukainya. Deal!",
                    "Sepertinya kau sedang butuh emas cepat ya? Baiklah, aku tidak akan menolak keuntungan cuma-cuma ini.",
                    "Bisnis yang bagus. Bagiku, bukan bagimu."
                ];
                $aiOutput = $closings[array_rand($closings)];
            }
            
            $_SESSION['merchant_talk'] = $aiOutput;
            $_SESSION['merchant_notif'] = "✓ Terjual: " . $sale['item']['name'] . " (+{$playerOffer} gold)";
        }
        unset($_SESSION['pending_sale']);
        $action = 'shop';
    } else {
        $aiConfig = $player['ai_config'] ?? null;
        if ($aiConfig && !empty($aiConfig['url']) && !empty($aiConfig['model'])) {
        $item = $sale['item'];
        $currentOffer = $sale['eval']['offer'];
        $sale['nego_turns']++;
        $turns = $sale['nego_turns'];
        
        $prompt = "Kamu adalah Zephyron, merchant yang sangat pelit dan suka mencibir di dunia post-apocalyptic. Kamu sedang bernegosiasi.
Karakter: Sangat pelit, sinis, meremehkan barang pemain, dan cepat marah jika pemain meminta harga terlalu tinggi. Gunakan Bahasa Indonesia.

ITEM: {$item['name']} | KUALITAS: {$item['rarity']} | KONDISI: {$item['condition']}
ESTIMASI HARGA PASAR: {$item['base_price']} Gold
TAWARAN AWALMU: {$sale['original_offer']} Gold
TAWARANMU SEKARANG: {$currentOffer} Gold
TAWARAN YANG DIMINTA PEMAIN: {$playerOffer} Gold
JUMLAH NEGOSIASI SEBELUMNYA: " . ($turns - 1) . " kali.

INSTRUKSI MOOD:
1. Jika ini negosiasi ke-1 atau ke-2, kamu masih cukup sabar, tapi jangan beri harga lebih dari pasar kecuali item LEGENDARY.
2. Jika ini negosiasi ke-3 ke atas, kamu mulai kesal. Kamu bisa MENURUNKAN tawaranmu dari harga sekarang sebagai hukuman karena pemain terlalu serakah.
3. Kabar buruk bagi pemain: Jika tawaran mereka sangat tidak masuk akal (misal 5x lipat harga tawaranmu), kamu akan MARAH dan menolak membeli barang ini (REJECT).
4. Gunakan dialog yang natural, singkat, dan mencerminkan mood sesuai jumlah percobaan negosiasi.

FORMAT RESPON:
[Dialog Zephyron]
---
NEW_OFFER: [Angka saja]
DECISION: [ACCEPT/COUNTER/REJECT]";

        $aiResponse = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
        
        if ($aiResponse) {
            // Parse response
            $parts = explode('---', $aiResponse);
            $dialog = trim($parts[0] ?? "Hmm... biarkan aku berpikir.");
            
            $newOffer = $currentOffer;
            $decision = 'COUNTER';
            
            if (preg_match('/NEW_OFFER:\s*(\d+)/i', $aiResponse, $matches)) {
                $newOffer = (int)$matches[1];
            }
            if (preg_match('/DECISION:\s*(\w+)/i', $aiResponse, $matches)) {
                $decision = strtoupper(trim($matches[1]));
            }

            $sale['eval']['comment'] = $dialog;
            $sale['eval']['offer'] = $newOffer;
            $sale['eval']['mood'] = "NEGO (" . $decision . ")";
            
            if ($decision === 'ACCEPT') {
                $output = "AI Merchant MENERIMA tawaranmu!";
            } elseif ($decision === 'REJECT') {
                $output = "AI Merchant MENOLAK negosiasi.";
            } else {
                $output = "AI Merchant memberikan penawaran balik.";
            }
        } else {
            $output = "Gagal terhubung ke AI Local untuk negosiasi.";
        }
    } else {
        $output = "Aktifkan Konfigurasi AI di AI Settings untuk fitur negosiasi!";
    }
    $action = 'confirm_sale';
    }
}

if ($action === 'cancel_sale') {
    unset($_SESSION['pending_sale']);
    $action = 'shop';
}

if ($action === 'map_shop') {
    $aiConfig = $player['ai_config'] ?? null;
    if ($aiConfig && !empty($aiConfig['url']) && !empty($aiConfig['model'])) {
        $validTypes = "abandoned_office, old_mansion, collapsed_warehouse, subway_ruins, ancient_temple, dungeon_entrance, dungeon_chamber, underground_lab, forgotten_library, cursed_crypt";
        $prompt = "Kamu adalah Zephyron, penguasa rahasia dan penjual peta kuno. Berikan 6 penawaran peta reruntuhan misterius. 
Untuk setiap peta, berikan:
1. Nama Peta (Contoh: Peta Kuil Cahaya Hilang)
2. Lore singkat (Contoh: Konon di sana emas mencair seperti air)
3. Harga (Antara 800 - 6000 Gold)
4. Kedalaman (Tingkat kesulitan, antara 5 - 12)
5. Sub-count (Jumlah ruangan per lokasi, antara 5 - 10)
6. Type (Pilih SATU yang paling relevan dari: {$validTypes})

Berikan respon dalam format JSON ARRAY object saja, tanpa teks lain:
[{\"name\": \"...\", \"lore\": \"...\", \"price\": 1000, \"depth\": 7, \"sub_count\": 8, \"type\": \"...\"}, ...]";
        
        $response = OllamaManager::generateResponse($aiConfig['url'], $aiConfig['model'], $prompt);
        $deals = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && !empty($deals)) {
            $_SESSION['map_deals'] = $deals;
        }
    }

    // Fallback if AI fails
    if (empty($_SESSION['map_deals'])) {
        $_SESSION['map_deals'] = [
            ['name' => 'Peta Labirin Besi', 'lore' => 'Bekas pabrik senjata yang masih memiliki sistem keamanan aktif.', 'price' => 1200, 'depth' => 6, 'sub_count' => 5, 'type' => 'collapsed_warehouse'],
            ['name' => 'Arsip Kota Tenggelam', 'lore' => 'Peta wilayah bawah laut yang kini mengering, tersohor dengan permatanya.', 'price' => 2500, 'depth' => 8, 'sub_count' => 7, 'type' => 'subway_ruins'],
            ['name' => 'Naskah Kuil Matahari', 'lore' => 'Lokasi pemujaan kuno yang menyimpan emas murni.', 'price' => 4000, 'depth' => 10, 'sub_count' => 8, 'type' => 'ancient_temple'],
            ['name' => 'Peta Menara Bayangan', 'lore' => 'Tempat paling berbahaya, penuh dengan artefak kegelapan.', 'price' => 5500, 'depth' => 12, 'sub_count' => 10, 'type' => 'cursed_crypt'],
            ['name' => 'Dokumen Reaktor Tua', 'lore' => 'Peta instalasi nuklir lama, banyak komponen elektronik langka.', 'price' => 1800, 'depth' => 7, 'sub_count' => 6, 'type' => 'underground_lab'],
            ['name' => 'Legenda Kastel Awan', 'lore' => 'Reruntuhan di pegunungan tinggi yang jarang terjamah.', 'price' => 3200, 'depth' => 9, 'sub_count' => 7, 'type' => 'old_mansion'],
        ];
    }
    $action = 'show_map_shop';
}

if ($action === 'buy_map' && isset($_POST['map_idx'])) {
    $idx = (int)$_POST['map_idx'];
    $deals = $_SESSION['map_deals'] ?? [];
    if (isset($deals[$idx])) {
        $map = $deals[$idx];
        if ($player['gold'] >= $map['price']) {
            $player['gold'] -= $map['price'];
            WorldManager::addPurchasedMaps($map);
            PlayerManager::savePlayer($player);
            $_SESSION['merchant_notif'] = "✓ Pembelian Berhasil: " . $map['name'] . ". 5 Lokasi baru telah ditambahkan ke Peta Dunia!";
            $_SESSION['merchant_talk'] = "Pilihan yang bijak. Informasi ini akan membuka jalan bagi kekayaanmu... atau kuburanmu.";
            unset($_SESSION['map_deals'][$idx]);
        } else {
            $_SESSION['merchant_talk'] = "Kau tidak punya cukup emas untuk pengetahuan berharga ini, teman.";
        }
    }
    $action = 'show_world';
}

// ═══════════════════════════════════════════════════
//  HELPERS
// ═══════════════════════════════════════════════════
function rarityColor(string $rarity): string {
    return [
        'common'    => '#aaa',
        'uncommon'  => '#4fc',
        'rare'      => '#48f',
        'epic'      => '#c4f',
        'legendary' => '#fa0',
    ][$rarity] ?? '#aaa';
}

function rarityLabel(string $rarity): string {
    return [
        'common'    => 'BIASA',
        'uncommon'  => 'TAK BIASA',
        'rare'      => 'LANGKA',
        'epic'      => 'EPIK',
        'legendary' => 'LEGENDA',
    ][$rarity] ?? strtoupper($rarity);
}

function dangerLabel(int $d): string {
    if ($d <= 2) return '<span style="color:#4f4">● AMAN</span>';
    if ($d <= 5) return '<span style="color:#fa0">▲ WASPADA</span>';
    if ($d <= 7) return '<span style="color:#f80">■ BERBAHAYA</span>';
    return '<span style="color:#f44">☠ MEMATIKAN</span>';
}

function inventorySize(array $player): string {
    $c = count($player['inventory']);
    return "{$c} item";
}

?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>RUINS EXPLORER // Terminal RPG</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Share+Tech+Mono&family=VT323&display=swap" rel="stylesheet">
<style>
  :root {
    --green:  #00ff88;
    --dim:    #00aa55;
    --dark:   #001a0a;
    --panel:  #001508;
    --border: #00441a;
    --warn:   #ffaa00;
    --danger: #ff4444;
    --rare:   #4488ff;
    --epic:   #cc44ff;
    --legend: #ffaa00;
    --white:  #ccffdd;
  }

  * { box-sizing: border-box; margin: 0; padding: 0; }

  body {
    background: var(--dark);
    color: var(--green);
    font-family: 'Share Tech Mono', monospace;
    font-size: 14px;
    line-height: 1.6;
    min-height: 100vh;
    overflow-x: hidden;
  }

  /* CRT scanline effect */
  body::after {
    content: '';
    position: fixed; inset: 0;
    background: repeating-linear-gradient(
      to bottom,
      transparent,
      transparent 2px,
      rgba(0,0,0,0.08) 2px,
      rgba(0,0,0,0.08) 4px
    );
    pointer-events: none;
    z-index: 999;
  }

  /* Flicker animation */
  @keyframes flicker {
    0%, 98%, 100% { opacity: 1; }
    99% { opacity: 0.92; }
  }
  body { animation: flicker 8s infinite; }

  @keyframes blink { 50% { opacity: 0; } }
  @keyframes scanline {
    0%   { top: -10%; }
    100% { top: 110%; }
  }
  @keyframes glow-pulse {
    0%, 100% { text-shadow: 0 0 8px var(--green); }
    50%       { text-shadow: 0 0 20px var(--green), 0 0 40px var(--green); }
  }
  @keyframes slide-in {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  .container {
    max-width: 900px;
    margin: 0 auto;
    padding: 10px;
  }

  /* Header */
  .terminal-header {
    border: 1px solid var(--border);
    background: var(--panel);
    padding: 8px 14px;
    margin-bottom: 6px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-radius: 2px;
  }
  .terminal-header .title {
    font-family: 'VT323', monospace;
    font-size: 22px;
    color: var(--green);
    animation: glow-pulse 3s infinite;
    letter-spacing: 2px;
  }
  .terminal-header .meta { color: var(--dim); font-size: 12px; }

  /* Statusbar */
  .statusbar {
    background: #001208;
    border: 1px solid var(--border);
    padding: 5px 14px;
    display: flex; gap: 20px;
    font-size: 12px;
    color: var(--dim);
    margin-bottom: 8px;
    flex-wrap: wrap;
  }
  .statusbar .stat-val { color: var(--green); font-weight: bold; }
  .statusbar .gold { color: var(--legend); }

  /* Main panel */
  .panel {
    border: 1px solid var(--border);
    background: var(--panel);
    padding: 14px;
    margin-bottom: 8px;
    animation: slide-in 0.2s ease;
    border-radius: 2px;
  }

  .panel-title {
    font-family: 'VT323', monospace;
    font-size: 20px;
    color: var(--green);
    border-bottom: 1px solid var(--border);
    margin-bottom: 14px;
    padding-bottom: 4px;
    letter-spacing: 1px;
    text-transform: uppercase;
  }

  /* Typewriter Effect */
  .typewriter {
    display: inline;
    border-right: 2px solid var(--green);
    white-space: pre-wrap;
    animation: blink-cursor 0.8s step-end infinite;
  }

  @keyframes blink-cursor {
    from, to { border-color: transparent }
    50% { border-color: var(--green); }
  }
    padding-bottom: 6px;
    margin-bottom: 12px;
    letter-spacing: 1px;
  }
  .panel-title::before { content: '▶ '; color: var(--dim); }

  /* Narrative text */
  .narrative {
    color: var(--white);
    font-size: 13px;
    line-height: 1.8;
    border-left: 3px solid var(--dim);
    padding-left: 12px;
    margin-bottom: 14px;
    white-space: pre-line;
  }

  /* Location cards */
  .loc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 8px;
  }
  .loc-card {
    border: 1px solid var(--border);
    padding: 10px;
    cursor: pointer;
    transition: all 0.15s;
    background: #001a08;
    border-radius: 2px;
  }
  .loc-card:hover { border-color: var(--green); background: #002210; }
  .loc-card.purchased-map { border-color: #fa0; box-shadow: 0 0 15px rgba(255, 170, 0, 0.15); }
  .loc-card.purchased-map:hover { border-color: #ff0; background: #1a1400; }
  .loc-card .loc-name { color: var(--green); font-size: 15px; margin-bottom: 4px; }
  .loc-card.purchased-map .loc-name { color: #fa0; }
  .loc-card .loc-desc { color: #888; font-size: 12px; line-height: 1.5; margin-bottom: 6px; }
  .loc-card .loc-meta { font-size: 11px; color: var(--dim); display: flex; justify-content: space-between; }

  /* Sub-area list */
  .area-list { display: flex; flex-direction: column; gap: 6px; }
  .area-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 12px;
    border: 1px solid var(--border);
    background: #001208;
    cursor: pointer;
    transition: all 0.15s;
    border-radius: 2px;
  }
  .area-row:hover:not(.explored) { border-color: var(--green); background: #002210; }
  .area-row.explored { opacity: 0.5; cursor: default; }
  .area-row .area-name { color: var(--white); }
  .area-row .area-right { display: flex; gap: 12px; font-size: 12px; align-items: center; }

  /* Items */
  .item-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 8px; }
  .item-card {
    border: 1px solid;
    padding: 10px;
    border-radius: 2px;
    background: #001208;
    transition: all 0.15s;
  }
  .item-card:hover { filter: brightness(1.15); }
  .item-name { font-size: 14px; margin-bottom: 3px; }
  .item-desc { font-size: 11px; color: #888; margin-bottom: 6px; line-height: 1.4; }
  .item-meta { font-size: 11px; display: flex; justify-content: space-between; }
  .rarity-badge {
    display: inline-block;
    padding: 1px 6px;
    font-size: 10px;
    border-radius: 2px;
    font-weight: bold;
    letter-spacing: 0.5px;
  }

  /* Inventory */
  .inv-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 7px 10px;
    border-bottom: 1px solid #001a08;
    transition: background 0.1s;
  }
  .inv-row:hover { background: #001a08; }
  .inv-left { flex: 1; }
  .inv-right { display: flex; gap: 10px; align-items: center; font-size: 12px; }

  /* Merchant */
  .merchant-box {
    border: 1px solid #334;
    background: #080812;
    padding: 14px;
    border-radius: 2px;
    margin-bottom: 12px;
  }
  .merchant-box .merchant-name {
    font-family: 'VT323', monospace;
    font-size: 20px;
    color: #aaf;
    margin-bottom: 6px;
  }
  .merchant-box .merchant-text { color: #ccc; font-size: 13px; line-height: 1.7; }

  /* Buttons */
  button, .btn {
    background: transparent;
    border: 1px solid var(--green);
    color: var(--green);
    font-family: 'Share Tech Mono', monospace;
    font-size: 13px;
    padding: 5px 14px;
    cursor: pointer;
    transition: all 0.15s;
    text-decoration: none;
    display: inline-block;
    border-radius: 2px;
  }
  button:hover, .btn:hover { background: var(--green); color: var(--dark); }
  .btn-warn { border-color: var(--warn); color: var(--warn); }
  .btn-warn:hover { background: var(--warn); color: #000; }
  .btn-danger { border-color: var(--danger); color: var(--danger); }
  .btn-danger:hover { background: var(--danger); color: #000; }
  .btn-sell { border-color: #fa0; color: #fa0; }
  .btn-sell:hover { background: #fa0; color: #000; }
  .btn-sm { padding: 3px 9px; font-size: 11px; }

  /* Nav */
  .nav { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }

  /* Output flash */
  .output-msg {
    background: #001a08;
    border: 1px solid var(--dim);
    padding: 6px 12px;
    margin-bottom: 8px;
    color: var(--green);
    font-size: 13px;
    animation: slide-in 0.2s;
    border-radius: 2px;
  }

  /* Prompt */
  .prompt-line {
    color: var(--dim);
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    font-size: 12px;
  }
  .cursor {
    display: inline-block;
    width: 8px; height: 14px;
    background: var(--green);
    animation: blink 1s step-end infinite;
    vertical-align: middle;
  }

  /* ASCII art */
  .ascii {
    font-family: 'Share Tech Mono', monospace;
    color: var(--dim);
    font-size: 11px;
    line-height: 1.25;
    margin-bottom: 20px;
    white-space: pre;
    overflow-x: auto;
    display: block;
  }

  /* Separator */
  .sep { border-top: 1px solid var(--border); margin: 12px 0; }

  /* Empty state */
  .empty { color: #444; text-align: center; padding: 20px; font-size: 13px; }

  /* Name form */
  input[type=text] {
    background: #001208;
    border: 1px solid var(--green);
    color: var(--green);
    font-family: 'Share Tech Mono', monospace;
    font-size: 14px;
    padding: 6px 10px;
    border-radius: 2px;
    outline: none;
    width: 220px;
  }
  input[type=text]:focus { border-color: #00ffaa; box-shadow: 0 0 8px rgba(0,255,100,0.2); }

  /* Scrollbar */
  ::-webkit-scrollbar { width: 6px; }
  ::-webkit-scrollbar-track { background: var(--dark); }
  ::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }

  @media (max-width: 600px) {
    .loc-grid { grid-template-columns: 1fr; }
    .item-grid { grid-template-columns: 1fr; }
    .statusbar { gap: 10px; }
  }

  .tag-new {
    display: inline-block;
    background: #003a18;
    border: 1px solid var(--dim);
    color: var(--dim);
    font-size: 10px;
    padding: 0 5px;
    margin-left: 5px;
    border-radius: 2px;
  }
  .tag-visited {
    display: inline-block;
    background: #1a1400;
    border: 1px solid #443;
    color: #665;
    font-size: 10px;
    padding: 0 5px;
    margin-left: 5px;
    border-radius: 2px;
  }

  /* AI Loading Overlay */
  #ai-loading {
    display: none;
    position: fixed;
    top: 0; left: 0; width: 100%; height: 100%;
    background: rgba(0, 10, 5, 0.95);
    z-index: 9999;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    font-family: 'VT323', monospace;
    pointer-events: all; /* Block interactions below */
    user-select: none;
  }
  body.loading-active {
    overflow: hidden;
    pointer-events: none;
  }
  .loading-box {
    border: 1px solid var(--green);
    padding: 30px;
    background: #001208;
    text-align: center;
    box-shadow: 0 0 30px rgba(0, 255, 100, 0.2);
    max-width: 400px;
    width: 90%;
  }
  .loading-title {
    font-size: 24px;
    color: var(--green);
    margin-bottom: 20px;
    letter-spacing: 2px;
    animation: glow-pulse 2s infinite;
  }
  .loading-bar-container {
    width: 100%;
    height: 4px;
    background: #002210;
    margin-bottom: 15px;
    overflow: hidden;
  }
  .loading-bar {
    width: 40%;
    height: 100%;
    background: var(--green);
    box-shadow: 0 0 10px var(--green);
    animation: loading-slide 1.5s infinite ease-in-out;
  }
  .loading-text {
    font-family: 'Share Tech Mono', monospace;
    font-size: 13px;
    color: var(--dim);
  }
  @keyframes loading-slide {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(250%); }
  }
  .loading-dots:after {
    content: '.';
    animation: dots 1.5s steps(5, end) infinite;
  }
  @keyframes dots {
    0%, 20% { content: '.'; }
    40% { content: '..'; }
    60% { content: '...'; }
    80%, 100% { content: ''; }
  }
</style>
</head>
<body>
<div id="ai-loading">
  <div class="loading-box">
    <div class="loading-title" id="loading-title">👣 PERJALANAN DIMULAI</div>
    <div class="loading-bar-container">
      <div class="loading-bar"></div>
    </div>
    <div class="loading-text" id="loading-text">Menyiapkan perbekalan dan memetakan rute<span class="loading-dots"></span></div>
    <div style="font-size:10px; color: #333; margin-top:10px;">SYSTEM STATUS: NAVIGATION ACTIVE // PATHFINDING...</div>
  </div>
</div>
<div class="container">

<!-- HEADER -->
<div class="terminal-header">
  <div>
    <div class="title">☠ RUINS EXPLORER</div>
    <div style="font-size:11px;color:var(--dim);">Text RPG // AI-Powered World Generation // v<?= VERSION ?></div>
  </div>
  <div class="meta" style="text-align:right">
    user@ruins:~$<span class="cursor"></span><br>
    <span style="font-size:11px"><?= date('Y-m-d H:i:s') ?></span>
  </div>
</div>

<!-- STATUS BAR -->
<div class="statusbar">
  <span>👤 <span class="stat-val"><?= htmlspecialchars($player['name']) ?></span></span>
  <span>⭐ LVL <span class="stat-val"><?= $player['level'] ?></span> [XP: <?= $player['xp'] ?>/<?= $player['level']*100 ?>]</span>
  <span class="gold">💰 <span class="stat-val"><?= number_format($player['gold']) ?> Gold</span></span>
  <span>🎒 <span class="stat-val"><?= inventorySize($player) ?></span></span>
  <span>🗺 Dijelajahi: <span class="stat-val"><?= $player['stats']['explored'] ?></span></span>
</div>

<?php if ($output): ?>
<div class="output-msg">» <?= $output ?></div>
<?php endif; ?>

<!-- NAV -->
<div class="nav">
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="home">
    <button type="submit">⌂ Terminal</button>
  </form>
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="explore_world">
    <button type="submit">🗺 Jelajahi Dunia</button>
  </form>
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="map_shop">
    <button type="submit" style="border-color:#fa0;color:#fa0">📜 Beli Map</button>
  </form>
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="inventory">
    <button type="submit">🎒 Inventaris</button>
  </form>
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="shop">
    <button type="submit" class="btn-sell">🪙 Merchant</button>
  </form>
  <form method="post" style="display:inline">
    <input type="hidden" name="action" value="ai_setup">
    <button type="submit" style="border-color:#48f;color:#48f">🤖 AI Settings</button>
  </form>
</div>

<!-- ═══ HOME ═══ -->
<?php if ($action === 'home'): ?>
<div class="panel">
  <div class="ascii">
╔════════════════════════════════════════════════════════════════════════════════════════════════════╗
║                                  SELAMAT DATANG DI RUINS EXPLORER                                  ║
║                           Jelajahi reruntuhan, temukan harta, jual ke AI                           ║
║                            Setiap lokasi di-generate secara unik oleh AI                           ║
╚════════════════════════════════════════════════════════════════════════════════════════════════════╝
  </div>
  <div class="narrative">Nama kamu: <strong style="color:var(--green)"><?= htmlspecialchars($player['name']) ?></strong>

Dunia reruntuhan menantimu. Gedung-gedung tua yang runtuh, dungeon gelap, kuil kuno — semuanya menyimpan harta dan misteri.

Gunakan menu di atas untuk mulai menjelajah. Setiap lokasi di-generate secara unik oleh AI engine, item yang kamu temukan juga ditentukan oleh AI berdasarkan tipe lokasi dan kedalaman dungeon.

Jual barang-barang langkamu ke Merchant AI yang memiliki kepribadian dan mood berbeda setiap sesi!</div>

  <div class="sep"></div>
  <div style="font-size:13px;color:var(--dim);margin-bottom:12px">Ganti nama penjelajah:</div>
  <form method="post" style="display:flex;gap:8px;align-items:center">
    <input type="hidden" name="action" value="set_name">
    <input type="text" name="name" placeholder="Nama penjelajah..." maxlength="30" value="<?= htmlspecialchars($player['name']) ?>">
    <button type="submit">✓ Set</button>
  </form>

  <div class="sep"></div>
  <div style="font-size:12px;color:var(--dim)">
    📊 Stats: Items ditemukan: <?= $player['stats']['items_found'] ?> | Gold earned: <?= number_format($player['stats']['gold_earned']) ?> | Eksplorasi: <?= $player['stats']['explored'] ?>
  </div>
</div>

<!-- ═══ WORLD MAP ═══ -->
<?php elseif ($action === 'show_world'): ?>
<div class="panel">
  <div class="panel-title">PETA DUNIA // PILIH LOKASI EKSPLORASI</div>
  
  <?php if (isset($_SESSION['merchant_talk'])): ?>
  <div class="merchant-box" style="border-color:#fa0; padding:10px; margin-bottom:10px;">
    <div style="font-size:11px; color:#fa0; margin-bottom:4px;">🧙 Zephyron:</div>
    <div style="font-size:13px; font-style:italic;">"<?= htmlspecialchars($_SESSION['merchant_talk']) ?>"</div>
    <?php unset($_SESSION['merchant_talk']); ?>
  </div>
  <?php endif; ?>

  <?php if (isset($_SESSION['merchant_notif'])): ?>
  <div style="margin-bottom:12px; padding:10px; background:rgba(0,255,100,0.1); border:1px solid rgba(0,255,100,0.2); color:var(--green); font-size:13px; font-family:'Share Tech Mono';">
    <?= $_SESSION['merchant_notif'] ?>
  </div>
  <?php unset($_SESSION['merchant_notif']); ?>
  <?php endif; ?>

  <div class="narrative">Dunia telah ter-generate. Lokasi permanen tersimpan di memori, sementara 'Rumor' adalah lokasi baru yang belum tentu ada selamanya.</div>
  <div class="loc-grid">
    <?php foreach (($_SESSION['available_locs'] ?? []) as $i => $loc): ?>
    <form method="post">
      <input type="hidden" name="action" value="enter_location">
      <input type="hidden" name="loc_idx" value="<?= $i ?>">
      <button type="submit" style="width:100%;text-align:left;padding:0;border:none;background:transparent">
        <?php $isPurchased = (strpos($loc['id'] ?? '', 'purchased_') === 0); ?>
        <div class="loc-card <?= $isPurchased ? 'purchased-map' : '' ?>">
          <div class="loc-name">
            <?= htmlspecialchars($loc['name']) ?>
            <?= ($loc['visited'] ?? 0) > 0 ? '<span class="tag-visited">sudah dikunjungi</span>' : '<span class="tag-new">BARU</span>' ?>
          </div>
          <div class="loc-desc"><?= htmlspecialchars($loc['description']) ?></div>
          <div class="loc-meta">
            <span>⚔ <?= dangerLabel($loc['danger']) ?></span>
            <span>📦 <?= count($loc['loot_pool'] ?? []) ?> item pool</span>
            <span>🚪 <?= count($loc['sub_areas'] ?? []) ?> area</span>
          </div>
        </div>
      </button>
    </form>
    <?php endforeach; ?>
  </div>
</div>

<!-- ═══ LOCATION DETAIL ═══ -->
<?php elseif ($action === 'show_location'): ?>
<?php $loc = $_SESSION['current_location'] ?? null; ?>
<?php if ($loc): ?>
<div class="panel">
  <div class="panel-title"><?= htmlspecialchars($loc['name']) ?></div>
  <div class="narrative"><?= htmlspecialchars($loc['description']) ?>

Kedalaman Dungeon: Level <?= $loc['depth'] ?> | Bahaya: <?= dangerLabel($loc['danger']) ?>
Kunjungan sebelumnya: <?= $loc['visited'] > 0 ? $loc['visited'] . 'x' : 'Belum pernah' ?></div>

  <div style="color:var(--dim);font-size:13px;margin-bottom:8px">Pilih area untuk dieksplorasi:</div>
  <div class="area-list">
    <?php foreach ($loc['sub_areas'] as $i => $area): ?>
    <form method="post">
      <input type="hidden" name="action" value="explore_area">
      <input type="hidden" name="area_idx" value="<?= $i ?>">
      <button type="submit" style="width:100%;text-align:left;padding:0;border:none;background:transparent" <?= $area['explored'] ? 'disabled' : '' ?>>
        <div class="area-row <?= $area['explored'] ? 'explored' : '' ?>">
          <div class="area-name">
            <?= $area['explored'] ? '✓ ' : '○ ' ?><?= htmlspecialchars($area['name']) ?>
            <?= $area['explored'] ? '<span style="color:#444;font-size:11px"> [sudah dijelajahi]</span>' : '' ?>
          </div>
          <div class="area-right">
            <?= dangerLabel($area['danger']) ?>
            <?php if (!$area['explored']): ?>
            <span style="color:var(--green);border:1px solid var(--border);padding:2px 8px;font-size:12px">MASUK →</span>
            <?php endif; ?>
          </div>
        </div>
      </button>
    </form>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- ═══ EXPLORATION RESULT ═══ -->
<?php elseif ($action === 'show_explore_result'): ?>
<?php $result = $_SESSION['last_explore'] ?? null; ?>
<?php if ($result): ?>
<div class="panel">
  <div class="panel-title">HASIL EKSPLORASI // <?= htmlspecialchars($result['subArea']['name']) ?></div>
  <div class="narrative"><?= htmlspecialchars($result['narrative']) ?></div>

  <?php if (!empty($result['items'])): ?>
  <div style="color:var(--green);margin-bottom:8px;font-size:13px">📦 Item Ditemukan:</div>
  <div class="item-grid">
    <?php foreach ($result['items'] as $item): ?>
    <?php $rc = rarityColor($item['rarity']); ?>
    <div class="item-card" style="border-color:<?= $rc ?>">
      <div class="item-name" style="color:<?= $rc ?>">
        <?= htmlspecialchars($item['name']) ?>
        <span class="rarity-badge" style="background:<?= $rc ?>22;color:<?= $rc ?>;border:1px solid <?= $rc ?>"><?= rarityLabel($item['rarity']) ?></span>
      </div>
      <div class="item-desc"><?= htmlspecialchars($item['description']) ?></div>
      <div class="item-meta">
        <span style="color:#555"><?= ucfirst($item['category']) ?> | <?= $item['condition'] ?></span>
        <span style="color:var(--legend)">~<?= number_format($item['base_price']) ?> gold</span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="empty">[ Area ini kosong — tidak ada yang ditemukan ]</div>
  <?php endif; ?>

  <div class="sep"></div>
  <div class="nav">
    <form method="post">
      <input type="hidden" name="action" value="show_location">
      <button type="submit">← Kembali ke Lokasi</button>
    </form>
    <form method="post">
      <input type="hidden" name="action" value="explore_world">
      <button type="submit">🗺 Lokasi Lain</button>
    </form>
    <form method="post">
      <input type="hidden" name="action" value="inventory">
      <button type="submit">🎒 Lihat Inventaris</button>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- ═══ INVENTORY ═══ -->
<?php elseif ($action === 'inventory'): ?>
<div class="panel">
  <div class="panel-title">INVENTARIS // <?= count($player['inventory']) ?> ITEM</div>
  <?php if (empty($player['inventory'])): ?>
  <div class="empty">[ Inventaris kosong — mulai jelajah untuk menemukan item ]</div>
  <?php else: ?>
  <div style="font-size:12px;color:var(--dim);margin-bottom:8px">Tip: Jual item ke Merchant untuk mendapat gold. Semakin langka, semakin mahal!</div>
  <?php foreach ($player['inventory'] as $i => $item): ?>
  <?php $rc = rarityColor($item['rarity']); ?>
  <div class="inv-row">
    <div class="inv-left">
      <span class="item-name" style="color:<?= $rc ?>"><?= htmlspecialchars($item['name']) ?></span>
      <span class="rarity-badge" style="background:<?= $rc ?>22;color:<?= $rc ?>;border:1px solid <?= $rc ?>;margin-left:6px"><?= rarityLabel($item['rarity']) ?></span>
      <div style="font-size:11px;color:#555;margin-top:2px"><?= htmlspecialchars($item['description']) ?> | kondisi: <?= $item['condition'] ?></div>
    </div>
    <div class="inv-right">
      <span style="color:var(--legend)">~<?= number_format($item['base_price']) ?>g</span>
      <form method="post">
        <input type="hidden" name="action" value="sell_item">
        <input type="hidden" name="inv_idx" value="<?= $i ?>">
        <button type="submit" class="btn-sell btn-sm">Jual</button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- ═══ SHOP / MERCHANT ═══ -->
<?php elseif ($action === 'shop' || $action === 'confirm_sale'): ?>
<div class="panel">
  <div class="panel-title">MERCHANT ZEPHYRON // AI TRADER</div>

  <div class="merchant-box">
    <div class="merchant-name">🧙 Zephyron Si Pedagang</div>
    <div class="merchant-text">
      <?php $text = $_SESSION['merchant_talk'] ?? '...'; ?>
      <em class="typewriter-container">"<span class="typewriter" data-text="<?= htmlspecialchars($text) ?>"></span>"</em>
    </div>
    <?php if (isset($_SESSION['merchant_notif'])): ?>
      <div style="margin-top:10px; padding:8px; background:rgba(0,255,100,0.1); border:1px solid rgba(0,255,100,0.2); color:var(--green); font-size:12px; font-family:'Share Tech Mono';">
        <?= $_SESSION['merchant_notif'] ?>
      </div>
      <?php unset($_SESSION['merchant_notif']); ?>
    <?php endif; ?>
  </div>

  <?php if ($action === 'confirm_sale' && isset($_SESSION['pending_sale'])): ?>
  <?php $sale = $_SESSION['pending_sale']; $item = $sale['item']; $eval = $sale['eval']; $rc = rarityColor($item['rarity']); ?>
  <div style="border:1px solid <?= $rc ?>;padding:14px;margin-bottom:12px;background:<?= $rc ?>0a;">
    <div style="color:<?= $rc ?>;font-size:16px;margin-bottom:8px"><?= htmlspecialchars($item['name']) ?></div>
    <div style="color:#888;font-size:12px;margin-bottom:10px"><?= htmlspecialchars($item['description']) ?></div>
    <div class="merchant-text" style="margin-bottom:10px;font-style:italic;color:#bbb">
      "<span class="typewriter" data-text="<?= htmlspecialchars($eval['comment']) ?>"></span>"
    </div>
    <div style="display:flex;gap:20px;align-items:center;font-size:14px">
      <span style="color:var(--dim)">Mood Merchant: <strong style="color:var(--warn)"><?= strtoupper($eval['mood']) ?></strong></span>
      <span style="color:var(--dim)">Penawaran: <strong style="color:var(--legend)"><?= number_format($eval['offer']) ?> Gold</strong></span>
      <span style="color:#555;font-size:12px">(harga pasar ~<?= number_format($item['base_price']) ?>g)</span>
    </div>
    <div class="sep"></div>
    <div style="display:flex;gap:8px">
      <form method="post">
        <input type="hidden" name="action" value="confirm_sell">
        <button type="submit" class="btn-sell">✓ Terima &amp; Jual</button>
      </form>
      <form method="post">
        <input type="hidden" name="action" value="cancel_sale">
        <button type="submit">✗ Tolak</button>
      </form>
    </div>

    <?php 
    $decision = $eval['mood'] ?? '';
    $canNegotiate = (strpos($decision, 'REJECT') === false && strpos($decision, 'ACCEPT') === false);
    ?>

    <?php if (isset($player['ai_config']['model'])): ?>
    <div class="sep"></div>
    <?php if ($canNegotiate): ?>
        <div style="font-size:12px;color:var(--dim);margin-bottom:10px;">💬 TAWAR HARGA (Percobaan ke-<?= $sale['nego_turns'] + 1 ?>):</div>
        <form method="post" style="display:flex;gap:8px;align-items:center">
          <input type="hidden" name="action" value="negotiate_offer">
          <input type="number" name="player_offer" value="<?= $eval['offer'] ?>" style="background:#001208; border:1px solid #48f; color:#48f; padding:5px 10px; border-radius:3px; outline:none; width:120px;" min="1">
          <button type="submit" style="border-color:#48f; color:#48f;">⚡ Nego dengan AI</button>
        </form>
    <?php else: ?>
        <div style="background: rgba(255,0,0,0.1); border: 1px solid var(--danger); padding: 8px; color: var(--danger); font-size: 12px;">
            ⚠️ Negosiasi berakhir. Zephyron sudah membuat keputusan final.
        </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="sep"></div>
    <div style="font-size:11px;color:#555">💡 Ingin tawar-menawar? Hubungkan AI Local di menu <span style="color:#48f">AI Settings</span>.</div>
    <?php endif; ?>
  </div>
<?php endif; ?>

  <?php if (empty($player['inventory'])): ?>
  <div class="empty">[ Inventaris kosong — tidak ada yang bisa dijual ]</div>
  <?php else: ?>
  <div style="font-size:12px;color:var(--dim);margin-bottom:8px">Inventory kamu (klik Jual untuk negosiasi dengan AI Merchant):</div>
  <?php foreach ($player['inventory'] as $i => $item): ?>
  <?php $rc = rarityColor($item['rarity']); ?>
  <div class="inv-row">
    <div class="inv-left">
      <span class="item-name" style="color:<?= $rc ?>"><?= htmlspecialchars($item['name']) ?></span>
      <span class="rarity-badge" style="background:<?= $rc ?>22;color:<?= $rc ?>;border:1px solid <?= $rc ?>;margin-left:6px"><?= rarityLabel($item['rarity']) ?></span>
      <div style="font-size:11px;color:#555;margin-top:2px"><?= $item['condition'] ?> | estimasi ~<?= number_format($item['base_price']) ?>g</div>
    </div>
    <div class="inv-right">
      <form method="post">
        <input type="hidden" name="action" value="sell_item">
        <input type="hidden" name="inv_idx" value="<?= $i ?>">
        <button type="submit" class="btn-sell btn-sm">Tawarkan</button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- ═══ MAP SHOP ═══ -->
<?php elseif ($action === 'show_map_shop'): ?>
<div class="panel">
  <div class="panel-title">INFORMATION BROKER // ZEPHYRON</div>
  <div class="narrative">Zephyron memutar sebuah gulungan tua. *"Dunia ini jauh lebih luas dari yang kau kira, Penjelajah. Peta-peta ini adalah hasil riset bertahun-tahun. Harganya mahal, tapi isinya... tak ternilai."*</div>

  <div class="merchant-box" style="border-color:#fa0;">
    <div style="font-family: 'VT323', monospace; font-size: 18px; color: #fa0; margin-bottom:10px;">📜 DAFTAR PETA TERSEDIA</div>
    
    <div class="loc-grid">
      <?php foreach (($_SESSION['map_deals'] ?? []) as $i => $m): ?>
      <div class="loc-card" style="border-color:rgba(255,170,0,0.3);">
        <div class="loc-name" style="color:#fa0;"><?= htmlspecialchars($m['name'] ?? 'Peta Tanpa Nama') ?></div>
        <div class="loc-desc" style="color:#ccc; font-style:italic; margin-bottom:10px;">"<?= htmlspecialchars($m['lore'] ?? 'Cerita hilang dalam debu.') ?>"</div>
        <div style="font-size:12px; margin-bottom:10px;">
          <span style="color:var(--dim)">Kedalaman Estimasi:</span> <span style="color:var(--white)"><?= $m['depth'] ?? '???' ?> Sub-area</span><br>
          <span style="color:var(--dim)">Isi:</span> <span style="color:var(--white)">5 Lokasi Strategis</span>
        </div>
        <form method="post">
          <input type="hidden" name="action" value="buy_map">
          <input type="hidden" name="map_idx" value="<?= $i ?>">
          <button type="submit" class="btn-sell" style="width:100%;" <?= $player['gold'] < ($m['price'] ?? 999999) ? 'disabled' : '' ?>>
            💰 <?= number_format($m['price'] ?? 0) ?> Gold
          </button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="sep"></div>
  <div style="font-size:12px; color:var(--dim);">
    💡 Setiap peta yang dibeli akan langsung membuka 5 lokasi permanen di Peta Dunia dengan tingkat kesulitan (kedalaman) yang tinggi.
  </div>
</div>

<!-- ═══ AI SETUP ═══ -->
<?php elseif ($action === 'ai_setup'): ?>
<div class="panel">
  <div class="panel-title">KONFIGURASI AI LOCAL // OLLAMA</div>
  <div class="narrative">Hubungkan Ruins Explorer dengan local AI engine kamu menggunakan Ollama. Ini akan memungkinkan narasi yang lebih dinamis dan interaksi yang lebih cerdas di masa depan.
  
  Default Ollama API Tags URL: <code>http://172.18.0.1:11434/api/tags</code></div>

  <div class="merchant-box" style="border-color:#48f; background: #08101a;">
    <div style="font-family: 'VT323', monospace; font-size: 18px; color: #48f; margin-bottom:10px;">⚙ PENGATURAN OLLAMA</div>
    
    <form method="post" style="display:flex; flex-direction:column; gap:15px;">
      <input type="hidden" name="action" value="ai_setup">
      <div>
        <label style="display:block; font-size:12px; color:var(--dim); margin-bottom:5px;">Ollama API/Tags URL:</label>
        <input type="text" name="fetch_url" style="width:100%;" value="<?= htmlspecialchars($_POST['fetch_url'] ?? $player['ai_config']['url'] ?? 'http://172.18.0.1:11434/api/tags') ?>">
      </div>
      <div>
        <button type="submit" name="fetch_models" value="1" class="btn" style="border-color:#48f; color:#48f;">🔍 Ambil Daftar Model</button>
      </div>
    </form>

    <?php 
    $models = [];
    if (isset($_POST['fetch_models'])) {
        $models = OllamaManager::fetchModels($_POST['fetch_url']);
        if (empty($models)) {
            $err = OllamaManager::$lastError ?: 'Gagal menghubungi Ollama. Pastikan Ollama berjalan dan URL benar.';
            echo '<div style="color:var(--danger); font-size:12px; margin-top:10px;">❌ ' . htmlspecialchars($err) . '</div>';
        }
    }
    ?>

    <?php if (!empty($models)): ?>
    <div class="sep"></div>
    <form method="post" style="display:flex; flex-direction:column; gap:15px;">
      <input type="hidden" name="action" value="save_ai_config">
      <input type="hidden" name="ollama_url" value="<?= htmlspecialchars($_POST['fetch_url']) ?>">
      
      <div>
        <label style="display:block; font-size:12px; color:var(--dim); margin-bottom:5px;">Pilih Model AI:</label>
        <select name="ollama_model" style="background:#001208; border:1px solid var(--green); color:var(--green); font-family:'Share Tech Mono'; padding:6px; width:100%; border-radius:2px; outline:none;">
          <?php foreach ($models as $m): ?>
            <option value="<?= htmlspecialchars($m['name']) ?>" <?= (isset($player['ai_config']['model']) && $player['ai_config']['model'] == $m['name']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($m['name']) ?> (<?= round($m['size'] / (1024*1024*1024), 2) ?> GB)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      
      <div>
        <button type="submit" class="btn" style="background:var(--green); color:var(--dark);">💾 Simpan Konfigurasi</button>
      </div>
    </form>
    <?php elseif (isset($player['ai_config'])): ?>
    <div class="sep"></div>
    <div style="font-size:13px;">
      <span style="color:var(--dim)">Model Aktif:</span> <strong style="color: #48f;"><?= htmlspecialchars($player['ai_config']['model']) ?></strong><br>
      <span style="color:var(--dim)">Endpoint:</span> <span style="font-size:11px; opacity:0.7;"><?= htmlspecialchars($player['ai_config']['url']) ?></span>
    </div>
    <?php endif; ?>
  </div>

  <div class="sep"></div>
  <div style="font-size:12px; color:var(--dim);">
    💡 <strong>Note:</strong> Saat ini AI Settings digunakan untuk integrasi masa depan. Hasil eksplorasi dan harga merchant masih menggunakan engine lokal deterministik untuk kecepatan dan stabilitas.
  </div>
</div>
<?php endif; ?>

<!-- PROMPT LINE -->
<div class="prompt-line">
  <span><?= htmlspecialchars($player['name']) ?>@ruins:~$</span>
  <span class="cursor"></span>
</div>

</div><!-- /container -->

<script>
document.addEventListener('DOMContentLoaded', () => {
    const elements = document.querySelectorAll('.typewriter');
    
    elements.forEach(el => {
        const text = el.getAttribute('data-text');
        let i = 0;
        const speed = 40; // ms per character

        function type() {
            if (i < text.length) {
                el.textContent += text.charAt(i);
                i++;
                setTimeout(type, speed);
            } else {
                el.style.borderRight = 'none'; // Remove cursor when done
            }
        }
        
        if (text && text !== '...') {
            type();
        } else {
            el.textContent = text;
            el.style.borderRight = 'none';
        }
    });
    // AI Loading Trigger
    const forms = document.querySelectorAll('form');
    const loadingOverlay = document.getElementById('ai-loading');
    const lTitle = document.getElementById('loading-title');
    const lText = document.getElementById('loading-text');
    
    forms.forEach(form => {
        form.addEventListener('submit', (e) => {
            const action = form.querySelector('input[name="action"]')?.value;
            const aiActions = ['explore_area', 'sell_item', 'negotiate_offer', 'ai_setup', 'enter_location', 'buy_map', 'explore_world'];
            
            if (aiActions.includes(action)) {
                // If already loading, prevent submission
                if (document.body.classList.contains('loading-active')) {
                    e.preventDefault();
                    return;
                }

                // Dynamic text based on action
                if (action === 'explore_area' || action === 'enter_location') {
                    lTitle.textContent = '👣 MENELUSURI RERUNTUHAN';
                    lText.innerHTML = 'Melangkah hati-hati melalui lorong gelap dan puing<span class="loading-dots"></span>';
                } else if (action === 'sell_item' || action === 'negotiate_offer') {
                    lTitle.textContent = '🪙 PROSES NEGOSIASI';
                    lText.innerHTML = 'Zephyron sedang meneliti keaslian barangmu<span class="loading-dots"></span>';
                } else if (action === 'buy_map' || action === 'explore_world') {
                    lTitle.textContent = '📜 MENCARI RUMOR';
                    lText.innerHTML = 'Membuka gulungan peta tua dan mendengarkan kabar angin<span class="loading-dots"></span>';
                } else {
                    lTitle.textContent = '⚙️ MEMPROSES DATA';
                    lText.innerHTML = 'Sistem sedang menyeimbangkan parameter dunia<span class="loading-dots"></span>';
                }

                loadingOverlay.style.display = 'flex';
                document.body.classList.add('loading-active');
                
                // Disable all buttons in the UI as a secondary measure
                document.querySelectorAll('button, input[type="submit"]').forEach(btn => {
                    btn.disabled = true;
                    btn.style.opacity = '0.5';
                    btn.style.cursor = 'not-allowed';
                });
            }
        });
    });
});
</script>

</body>
</html>
