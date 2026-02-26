# RUINS EXPLORER — AI Agent Handoff Document
> **Document Type:** Technical Handoff README for AI Agent  
> **Project:** Ruins Explorer — Text-Based RPG with Local AI Engine (PHP)  
> **Version:** 1.0.0  
> **Handoff Date:** 2026-02-26  
> **Status:** MVP Complete — Ready for Extension  

---

## 🎯 PROJECT OVERVIEW FOR INCOMING AI AGENT

Kamu menerima proyek **Ruins Explorer**, sebuah text-based RPG berbasis PHP dengan tampilan terminal Linux (CRT aesthetic). Proyek ini memiliki **local AI engine** yang berjalan sepenuhnya tanpa API eksternal — semua logika generate world, item, rarity, dan merchant behavior berjalan secara deterministik menggunakan seed-based pseudorandom.

### Core Vision
Pemain menjelajahi reruntuhan dunia fiksi (gedung tua, dungeon, kuil kuno), menemukan item dengan rarity system, dan menjual ke AI merchant yang memiliki kepribadian dinamis. Setiap lokasi ter-generate unik oleh AI dan tersimpan permanen — pemain selalu merasakan tempat baru.

**Future goal yang belum diimplementasi:** NFT-ifikasi item (setiap item punya unique seed-based ID yang siap dijadikan token).

---

## 📁 FILE STRUCTURE

```
project/
├── ruins_explorer.php          ← MAIN FILE (single-file app, semua logic di sini)
├── ruins_data/                 ← AUTO-CREATED saat game pertama dijalankan
│   ├── world.json              ← Persistent world state (semua lokasi yang pernah di-generate)
│   └── player.json             ← Player state (gold, inventory, stats, level)
└── README.md                   ← File ini
```

> **PENTING:** Seluruh game logic ada dalam satu file `ruins_explorer.php`. Tidak ada dependency eksternal, tidak ada Composer, tidak ada npm. PHP 7.4+ sudah cukup.

---

## 🏗️ ARSITEKTUR SISTEM

### Class Structure

```
ruins_explorer.php
├── AIEngine              ← Core AI/Logic Engine (PURE STATIC CLASS)
│   ├── generateLocation()        → Buat lokasi baru dari seed
│   ├── generateSubAreas()        → Buat sub-area dalam lokasi
│   ├── generateLootPool()        → Buat pool item untuk lokasi
│   ├── generateItem()            → Generate satu item dengan rarity
│   ├── getItemCategories()       → Mapping tipe lokasi → kategori item
│   ├── getItemsByCategory()      → Database item per kategori + rarity
│   ├── calculateBasePrice()      → Hitung harga dasar berdasar rarity + depth
│   ├── getCondition()            → Generate kondisi item
│   ├── merchantEvaluate()        → AI merchant beri penawaran
│   ├── getMerchantComment()      → AI merchant dialog berdasar mood
│   └── generateNarrative()       → Generate narasi eksplorasi
│
├── WorldManager          ← Persistent World CRUD
│   ├── loadWorld()               → Baca world.json
│   ├── saveWorld()               → Tulis world.json
│   ├── getOrCreateLocation()     → Ambil atau generate lokasi
│   ├── getAvailableLocations()   → Ambil 5 lokasi untuk ditampilkan
│   ├── exploreSubArea()          → Aksi eksplorasi (loot extraction)
│   └── saveLocationToWorld()     → Simpan lokasi baru ke world
│
├── PlayerManager         ← Player State Management
│   ├── loadPlayer()              → Baca player.json
│   ├── savePlayer()              → Tulis player.json
│   ├── newPlayer()               → Inisialisasi player baru
│   ├── addToInventory()          → Tambah item ke inventory
│   ├── addXP()                   → Tambah XP + level up otomatis
│   └── sellItem()                → Jual item (hapus dari inv, tambah gold)
│
└── Game Controller       ← HTTP Action Handler (procedural, bawah class)
    └── Handles: home, set_name, explore_world, enter_location,
                 explore_area, shop, sell_item, confirm_sell, cancel_sale
```

---

## 🤖 AI ENGINE — CARA KERJA DETAIL

### 1. Seed-Based Determinism

AI Engine menggunakan fungsi `seededRand()` dan `seededFloat()` yang me-reset `mt_srand()` berdasarkan string seed sebelum setiap random call. Ini membuat semua generate **reproducible** — lokasi yang sama selalu punya karakteristik yang sama.

```php
// Contoh: lokasi 'loc_abc123' dengan depth 2 SELALU generate tipe yang sama
private static function seededRand(string $seed, int $min, int $max): int {
    $hash = crc32($seed . 'ruins_ai_v1');
    mt_srand(abs($hash));
    return mt_rand($min, $max);
}
```

**Catatan untuk agent:** Jika ingin mengubah generation algorithm, ganti suffix string salt (`'ruins_ai_v1'`) untuk invalidate semua seed lama, atau tambah versioning.

### 2. Rarity System

| Rarity | Probabilitas Base | Warna | Multiplier Harga |
|--------|-------------------|-------|-----------------|
| common | ~70% | `#aaa` | 1x |
| uncommon | ~25% | `#4fc` | 5x |
| rare | ~10% | `#48f` | 20x |
| epic | ~2% | `#c4f` | 100x |
| legendary | ~0.5% | `#fa0` | 500x |

**Depth Bonus:** Setiap level kedalaman dungeon menambah `+0.02` ke probability threshold, meningkatkan peluang rare+ items.

### 3. Location Types (10 Tipe)

```
abandoned_office, old_mansion, collapsed_warehouse, subway_ruins,
ancient_temple, dungeon_entrance, dungeon_chamber, underground_lab,
forgotten_library, cursed_crypt
```

Setiap tipe punya:
- Nama + deskripsi unik
- Set sub-area template yang relevan
- Preferred item categories (mapping di `getItemCategories()`)

### 4. Item Database

14 kategori item, masing-masing punya 5 tier rarity. Database ada di method `getItemsByCategory()`. Saat ini berisi **~90+ item unik**.

```
document, antique, jewelry, artifact, crystal, weapon, armor,
electronic, tool, chemical, misc, supply, relic, currency, painting
```

### 5. Merchant AI Behavior

Merchant menggunakan **mood system** (0.0–1.0 float dari seed):
- `< 0.25` → **pelit** (tawaran ~30–50% dari base price)
- `0.25–0.50` → **biasa** (tawaran ~40–60%)
- `0.50–0.75` → **ramah** (tawaran ~55–75%)
- `> 0.75` → **royal** (tawaran ~70–100%)

Multiplier final: `base_price × rarity_mult × condition_mult × mood_mult`

Merchant **negotiable** jika mood > 0.4 (flag tersedia di response, belum diimplementasi dalam UI).

---

## 💾 DATA SCHEMAS

### world.json

```json
{
  "locations": {
    "loc_abc123": {
      "id": "loc_abc123",
      "type": "ancient_temple",
      "name": "Kuil Kuno",
      "description": "...",
      "depth": 3,
      "danger": 7,
      "sub_areas": [
        {
          "id": "loc_abc123_s0",
          "name": "Ruang Altar",
          "danger": 6,
          "explored": false,
          "loot_found": []
        }
      ],
      "discovered": 1740000000,
      "visited": 2,
      "loot_pool": [
        {
          "id": "loc_abc123_item0",
          "name": "Topeng Perunggu Ritual",
          "description": "...",
          "category": "artifact",
          "rarity": "rare",
          "base_price": 280,
          "weight": 3,
          "condition": "baik",
          "quantity": 1
        }
      ]
    }
  },
  "generated_at": 1740000000
}
```

### player.json

```json
{
  "name": "Penjelajah",
  "gold": 250,
  "level": 3,
  "xp": 45,
  "inventory": [ /* array of item objects */ ],
  "stats": {
    "explored": 12,
    "items_found": 28,
    "gold_earned": 850
  },
  "created_at": 1740000000
}
```

---

## 🎮 GAME FLOW

```
[HOME] → set name, lihat stats
   ↓
[EXPLORE WORLD] → AI generate 5 lokasi (3 dari DB + 2 fresh)
   ↓
[ENTER LOCATION] → lihat detail + list sub-areas
   ↓
[EXPLORE SUB-AREA] → AI roll items dari loot_pool → item masuk inventory
   ↓
[INVENTORY] → lihat semua item
   ↓
[MERCHANT/SHOP] → pilih item → AI merchant evaluate → accept/reject
   ↓
[GOLD +] → kembali ke explore
```

### XP System
- Eksplorasi sub-area: +10 XP
- Per item ditemukan: +5 XP  
- Per item dijual: +5 XP
- Level up: setiap `level × 100` XP

---

## 🚀 HOW TO RUN

```bash
# Development
php -S localhost:8080 ruins_explorer.php

# Production (Apache/Nginx)
# Pastikan PHP 7.4+, tidak perlu extension tambahan
# ruins_data/ harus writable oleh web server

# Reset game world
rm -rf ruins_data/

# Reset hanya player
rm ruins_data/player.json
```

**Requirements:**
- PHP 7.4+ (native, tanpa extension tambahan)
- File write permission di direktori yang sama
- Tidak perlu database, Composer, atau npm

---

## 🔧 FITUR YANG BELUM DIIMPLEMENTASI (TODO LIST)

Berikut fitur yang diminta owner tapi belum ada di v1.0.0:

### 🔴 HIGH PRIORITY

| Fitur | Deskripsi | Lokasi yang Tepat |
|-------|-----------|-------------------|
| **Combat System** | Battle random saat explore area berbahaya (danger ≥ 6) | `WorldManager::exploreSubArea()` → tambah combat roll |
| **Negosiasi Harga** | Player bisa counter-offer ke merchant (UI sudah ada flag `negotiable`) | `AIEngine::merchantEvaluate()` + action `counter_offer` |
| **Map Visual** | ASCII map sederhana yang tumbuh seiring eksplorasi | Tambah class `MapRenderer` |
| **Save Slots** | Multiple save game | Rename `player.json` → `player_{slot}.json` |

### 🟡 MEDIUM PRIORITY

| Fitur | Deskripsi | Catatan |
|-------|-----------|---------|
| **Crafting System** | Combine item biasa → item baru | Butuh recipe database di `AIEngine` |
| **Quest System** | AI generate misi eksplorasi dengan reward | Tambah `quest_pool` di `world.json` |
| **Item Identification** | Item unidentified saat found, butuh di-identify | Tambah `identified: bool` ke item schema |
| **Random Events** | Kejadian random saat explore (terjebak, bonus loot, dll) | Tambah di `exploreSubArea()` |
| **Leaderboard** | Ranking gold earned, items found | Butuh shared storage (DB atau file global) |

### 🟢 NFT INTEGRATION (Future)

| Fitur | Deskripsi | Catatan Teknis |
|-------|-----------|----------------|
| **Wallet Connect** | Connect MetaMask/WalletConnect | Butuh JavaScript Web3 library |
| **Mint Item** | Mint item dari inventory ke NFT | Tiap item punya `id` unik (seed-based), siap jadi token ID |
| **Marketplace** | Jual beli NFT item antar player | Butuh smart contract + backend database |
| **Rarity On-chain** | Verifikasi rarity di blockchain | Bisa encode rarity sebagai attribute NFT metadata |

**Catatan NFT:** Item ID format saat ini: `loc_{locId}_item{n}`. Untuk NFT, perlu diganti ke UUID atau hash yang lebih robust dan collision-resistant.

---

## 🐛 KNOWN ISSUES & LIMITATIONS

1. **Race Condition pada World Save:** Jika dua tab browser explore bersamaan, bisa terjadi write collision di `world.json`. Fix: implementasi file locking (`flock()`) di `saveWorld()`.

2. **Session Dependency:** `$_SESSION['available_locs']` dan `$_SESSION['current_location']` menyimpan object besar. Jika session expire saat explore, bisa error. Fix: tambah fallback load dari world.json jika session kosong.

3. **Loot Pool Depletion:** Setelah semua sub-area dieksplorasi, loot pool habis. Area yang dikunjungi ulang tidak spawn item baru. **Ini by design** — tapi bisa tambah "respawn timer" jika diinginkan.

4. **No Input Sanitization pada Name:** Nama player di-`htmlspecialchars` saat display tapi belum divalidasi panjang di server side untuk semua action.

5. **PHP `mt_srand` Global State:** `seededRand()` mengubah global seed state setiap call. Jika ada kode lain yang bergantung pada `mt_rand()` tanpa seed, hasilnya bisa tidak konsisten. Fix: gunakan custom PRNG class yang tidak mempengaruhi global state.

---

## 🎨 UI/STYLING NOTES

- **Font:** `Share Tech Mono` (body text) + `VT323` (headers/titles) dari Google Fonts
- **Color Palette:** Terminal green (`#00ff88`) di atas dark background (`#001a0a`)
- **CRT Effect:** Scanline overlay via CSS `::after` pseudo-element + flicker animation
- **Responsive:** Grid layout collapse ke single column di < 600px
- **Animations:** `slide-in` untuk panel transitions, `blink` untuk cursor, `glow-pulse` untuk title

Semua styling ada dalam `<style>` tag di dalam file PHP (inline). Tidak ada external CSS file.

---

## 🔌 INTEGRATION POINTS

Jika ingin connect ke sistem lain:

### REST API (jika dibutuhkan)
Tambah header check di awal file:
```php
if ($_SERVER['HTTP_ACCEPT'] === 'application/json') {
    // Return JSON response instead of HTML
    header('Content-Type: application/json');
    echo json_encode($responseData);
    exit;
}
```

### Database Migration (dari JSON ke MySQL/SQLite)
Replace methods di `WorldManager` dan `PlayerManager`:
- `loadWorld()` → `SELECT * FROM locations`
- `saveWorld()` → `INSERT/UPDATE locations`
- `loadPlayer()` → `SELECT * FROM players WHERE id = ?`

### WebSocket (untuk multiplayer)
`AIEngine` sudah stateless (pure functions), aman digunakan dalam async context. Hanya `WorldManager` yang perlu locking mechanism untuk concurrent access.

---

## 📋 CONTEXT UNTUK AI AGENT

### Apa yang sudah solid dan jangan diubah tanpa alasan kuat:
- Seed algorithm di `seededRand()` — mengubah salt string akan break semua world yang tersimpan
- Item schema di `world.json` dan `player.json` — backward compatibility penting
- Rarity probability thresholds — sudah di-balance untuk gameplay feel

### Apa yang fleksibel dan bisa dikembangkan:
- Merchant dialog strings di `getMerchantComment()` — bisa ditambah/diganti bebas
- Item database di `getItemsByCategory()` — tambah item baru kapan saja
- UI/styling — sepenuhnya terpisah dari logic, aman dimodifikasi
- Action handler di Game Controller — tambah action baru dengan pola yang sama

### Pola kode yang digunakan:
- **PHP 7.4 compatible** — tidak ada named arguments, union types, atau fitur PHP 8+
- **No OOP inheritance** — semua class flat static, tidak ada extends
- **POST-Redirect pattern tidak diimplementasi** — page reload via POST bisa trigger resubmit, ini acceptable untuk single-player local game tapi perlu di-fix untuk production

### Bahasa:
- **UI Text:** Bahasa Indonesia
- **Code Comments:** Minimal (kode cukup self-explanatory)
- **Variable names:** English (standard coding practice)

---

## 📞 HANDOFF CHECKLIST

Sebelum melanjutkan development, pastikan:

- [ ] Baca seluruh `AIEngine` class untuk memahami generation logic
- [ ] Test run: `php -S localhost:8080 ruins_explorer.php`
- [ ] Explore minimal 3 lokasi berbeda untuk familiar dengan flow
- [ ] Coba jual item ke merchant untuk lihat mood variation
- [ ] Cek `ruins_data/world.json` setelah explore untuk memahami data structure
- [ ] Konfirmasi fitur prioritas dengan owner sebelum mulai implementasi

---

*Dokumen ini di-generate sebagai handoff packet untuk AI agent yang akan melanjutkan development Ruins Explorer. Semua informasi dalam dokumen ini mencerminkan state proyek pada versi 1.0.0.*
