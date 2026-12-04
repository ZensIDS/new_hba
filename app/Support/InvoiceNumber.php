<?php

namespace App\Support;

use App\Models\Outlet;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya sumber nomor invoice penjualan.
 *
 * Template per outlet = teks bebas + token, mis. "INV/{OUTLET}/{CUST}/{BLN_ROMAWI}/{TAHUN}/{URUT:3}".
 * Nomor dibuat sekali saat checkout, disimpan di penjualans.invoice_number, lalu semua layar membaca nomor itu.
 */
class InvoiceNumber
{
    public const DEFAULT_TEMPLATE = 'INV/{OUTLET}/{CUST}/{BLN_ROMAWI}/{TAHUN}/{URUT:3}';

    public const RESETS = [
        'never' => 'Tidak pernah',
        'monthly' => 'Per bulan',
        'yearly' => 'Per tahun',
        'daily' => 'Per hari',
    ];

    public const TOKENS = [
        'URUT' => 'Nomor urut ({URUT:3} = 007)',
        'HARI' => 'Tanggal 2 digit',
        'BULAN' => 'Bulan angka 2 digit',
        'BLN_ROMAWI' => 'Bulan romawi',
        'TAHUN' => 'Tahun 4 digit',
        'TAHUN2' => 'Tahun 2 digit',
        'OUTLET' => 'Nama depan outlet',
        'KODE_OUTLET' => 'Kode singkat outlet',
        'CUST' => 'Kode / singkatan customer',
    ];

    public const DATE_FORMATS = [
        'd/m/Y' => '01/12/2026',
        'j F Y' => '1 Desember 2026',
        'd M Y' => '01 Des 2026',
        'd-m-Y' => '01-12-2026',
        'Y-m-d' => '2026-12-01',
    ];

    private const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    private const MONTHS_LONG = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Daftar pesan error; kosong = template valid. */
    public static function validateTemplate(?string $template): array
    {
        $template = (string) $template;
        $errors = [];

        if (trim($template) === '') {
            return ['Template nomor invoice wajib diisi.'];
        }
        if (mb_strlen($template) > 100) {
            $errors[] = 'Template maksimal 100 karakter.';
        }

        $urutCount = 0;
        $literal = preg_replace_callback('/\{([^{}]*)\}/', function ($m) use (&$errors, &$urutCount) {
            if (! preg_match('/^([A-Z0-9_]+)(?::(\d+))?$/', $m[1], $p) || ! isset(self::TOKENS[$p[1]])) {
                $errors[] = 'Token tidak dikenal: {'.$m[1].'}.';

                return '';
            }
            if (isset($p[2]) && $p[1] !== 'URUT') {
                $errors[] = 'Hanya {URUT} yang boleh memakai jumlah digit (mis. {URUT:3}); ditemukan {'.$m[1].'}.';
            }
            if ($p[1] === 'URUT') {
                $urutCount++;
                if (isset($p[2]) && ((int) $p[2] < 1 || (int) $p[2] > 10)) {
                    $errors[] = 'Jumlah digit {URUT:n} harus antara 1 dan 10.';
                }
            }

            return '';
        }, $template);

        if ($urutCount === 0) {
            $errors[] = 'Template wajib mengandung {URUT}.';
        } elseif ($urutCount > 1) {
            $errors[] = 'Template hanya boleh mengandung satu {URUT}.';
        }

        if (preg_match('/[{}]/', (string) $literal)) {
            $errors[] = 'Tanda kurung { } tidak seimbang.';
        } elseif (! preg_match('/^[A-Za-z0-9\/\-._ ]*$/', (string) $literal)) {
            $errors[] = 'Teks manual hanya boleh huruf, angka, spasi, dan / - . _';
        }

        return array_values(array_unique($errors));
    }

    public static function shiftDate(Carbon $date, int $offset): Carbon
    {
        $offset = max(-1, min(1, $offset));

        return $date->copy()->addDays($offset);
    }

    public static function periodKey(string $reset, Carbon $shifted): string
    {
        return match ($reset) {
            'never' => 'all',
            'yearly' => $shifted->format('Y'),
            'daily' => $shifted->format('Y-m-d'),
            default => $shifted->format('Y-m'),
        };
    }

    /** Singkatan customer: kode_customer, fallback singkatan nama (logika lama). */
    public static function customerCode(?object $customer): string
    {
        $abbr = mb_strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($customer->kode_customer ?? '')));
        if ($abbr !== '') {
            return $abbr;
        }

        $name = (string) ($customer->name ?? 'Umum');
        foreach (preg_split('/[^A-Za-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // Kata angka (07) atau kapital semua (SPPG) dipakai utuh; kata biasa diambil huruf depannya.
            $isWhole = ctype_digit($word) || (strlen($word) > 1 && $word === strtoupper($word));
            $abbr .= $isWhole ? $word : mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $abbr !== '' ? $abbr : 'UMUM';
    }

    public static function outletFirstWord(?object $outlet): string
    {
        $first = preg_split('/\s+/', trim((string) ($outlet->name ?? 'LUWES')))[0] ?: 'LUWES';

        return mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $first) ?: 'LUWES');
    }

    /** Susun teks nomor dari template (murni, tanpa database). $sequence = nomor urut sudah final. */
    public static function render(?object $outlet, ?object $customer, Carbon $at, int $sequence): string
    {
        $template = trim((string) ($outlet->invoice_template ?? '')) ?: self::DEFAULT_TEMPLATE;
        $shifted = self::shiftDate($at, (int) ($outlet->invoice_date_offset ?? 0));

        $outletCode = self::outletFirstWord($outlet);
        $kodeOutlet = mb_strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($outlet->kode_outlet ?? ''))) ?: $outletCode;

        return preg_replace_callback('/\{([A-Z0-9_]+)(?::(\d+))?\}/', function ($m) use ($shifted, $sequence, $outletCode, $kodeOutlet, $customer) {
            return match ($m[1]) {
                'URUT' => str_pad((string) $sequence, isset($m[2]) ? max(1, (int) $m[2]) : 1, '0', STR_PAD_LEFT),
                'HARI' => $shifted->format('d'),
                'BULAN' => $shifted->format('m'),
                'BLN_ROMAWI' => self::ROMAN[$shifted->month - 1],
                'TAHUN' => $shifted->format('Y'),
                'TAHUN2' => $shifted->format('y'),
                'OUTLET' => $outletCode,
                'KODE_OUTLET' => $kodeOutlet,
                'CUST' => self::customerCode($customer),
                default => $m[0],
            };
        }, $template);
    }

    /**
     * Ambil nomor berikutnya dan naikkan counter outlet. WAJIB dipanggil di dalam DB::transaction
     * (checkout) supaya lockForUpdate efektif; nomor yang dihapus tidak pernah dipakai ulang.
     */
    public static function generate(Outlet $outlet, ?object $customer, ?Carbon $at = null): string
    {
        $at = $at ?? now();
        $shifted = self::shiftDate($at, (int) ($outlet->invoice_date_offset ?? 0));
        $key = self::periodKey((string) ($outlet->invoice_reset ?: 'monthly'), $shifted);

        // Counter periode ini belum ada -> buat. Titik awalnya TIDAK selalu 0 (lihat initialCounter()),
        // supaya nomor melanjutkan nota yang sudah ada dan tidak kembali ke 001.
        $exists = DB::table('invoice_sequences')->where('outlet_id', $outlet->id)->where('period_key', $key)->exists();
        if (! $exists) {
            DB::table('invoice_sequences')->insertOrIgnore([
                'outlet_id' => $outlet->id,
                'period_key' => $key,
                'last_number' => self::initialCounter($outlet, $shifted),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $row = DB::table('invoice_sequences')
            ->where('outlet_id', $outlet->id)
            ->where('period_key', $key)
            ->lockForUpdate()
            ->first();

        $next = (int) $row->last_number + 1;

        // Pengaman: lewati nomor yang sudah dipakai outlet ini (termasuk nota yang sudah di-soft-delete),
        // mis. setelah "Mulai dari nomor" diubah atau reset diganti. Nomor tidak pernah kembar / dipakai ulang.
        for ($attempt = 0; $attempt < 1000; $attempt++, $next++) {
            $candidate = self::render($outlet, $customer, $at, $next);

            $taken = DB::table('penjualans')
                ->where('outlet_id', $outlet->id)
                ->where('invoice_number', $candidate)
                ->exists();

            if (! $taken) {
                DB::table('invoice_sequences')->where('id', $row->id)->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

                return $candidate;
            }
        }

        throw new \RuntimeException('Gagal membuat nomor invoice yang unik. Periksa template nomor invoice outlet.');
    }

    /**
     * Nilai awal counter untuk periode yang baru dibuat = yang terbesar dari:
     *  - "Mulai dari nomor" - 1 (hanya untuk counter pertama outlet), dan
     *  - jumlah nota outlet yang SUDAH ada di periode itu (mis. nota sebelum fitur ini aktif), supaya lanjut, bukan 001.
     */
    private static function initialCounter(Outlet $outlet, Carbon $shifted): int
    {
        $first = ! DB::table('invoice_sequences')->where('outlet_id', $outlet->id)->exists();
        $base = $first ? max(0, (int) ($outlet->invoice_seq_start ?? 1) - 1) : 0;

        $offset = max(-1, min(1, (int) ($outlet->invoice_date_offset ?? 0)));
        $query = DB::table('penjualans')->where('outlet_id', $outlet->id);

        $range = match ((string) ($outlet->invoice_reset ?: 'monthly')) {
            'never' => null,
            'yearly' => [$shifted->copy()->startOfYear(), $shifted->copy()->endOfYear()],
            'daily' => [$shifted->copy()->startOfDay(), $shifted->copy()->endOfDay()],
            default => [$shifted->copy()->startOfMonth(), $shifted->copy()->endOfMonth()],
        };
        if ($range) {
            // Periode dihitung dari tanggal yang sudah digeser; created_at nota memakai waktu asli, jadi geser balik.
            $query->whereBetween('created_at', [$range[0]->subDays($offset), $range[1]->subDays($offset)]);
        }

        return max($base, (int) $query->count());
    }

    /**
     * Paksa nomor urut BERIKUTNYA di periode berjalan (dipakai saat "Mulai dari nomor" diubah di setting outlet),
     * mis. lanjut dari nomor manual lama. Hanya mengubah nota berikutnya; nota yang sudah tersimpan tidak berubah.
     */
    public static function setNextNumber(Outlet $outlet, int $next, ?Carbon $at = null): void
    {
        $shifted = self::shiftDate($at ?? now(), (int) ($outlet->invoice_date_offset ?? 0));
        $key = self::periodKey((string) ($outlet->invoice_reset ?: 'monthly'), $shifted);

        DB::transaction(function () use ($outlet, $key, $next) {
            DB::table('invoice_sequences')->insertOrIgnore([
                'outlet_id' => $outlet->id,
                'period_key' => $key,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('invoice_sequences')
                ->where('outlet_id', $outlet->id)
                ->where('period_key', $key)
                ->lockForUpdate()
                ->update(['last_number' => max(0, $next - 1), 'updated_at' => now()]);
        });
    }

    /** Contoh hasil untuk form pengaturan (memakai render() yang sama). */
    public static function preview(array $settings, ?Carbon $at = null): string
    {
        $outlet = (object) [
            'name' => $settings['name'] ?? 'Luwes Pacitan',
            'invoice_template' => $settings['invoice_template'] ?? self::DEFAULT_TEMPLATE,
            'invoice_date_offset' => (int) ($settings['invoice_date_offset'] ?? 0),
            'kode_outlet' => $settings['kode_outlet'] ?? null,
        ];
        $customer = (object) ['kode_customer' => 'SPPG07', 'name' => 'SPPG 07'];

        return self::render($outlet, $customer, $at ?? now(), max(1, (int) ($settings['invoice_seq_start'] ?? 1)));
    }

    /** Tanggal invoice / pengiriman / tanda tangan untuk print, sesuai aturan print outlet. */
    public static function printDatesFor(?object $outlet, ?Carbon $at): array
    {
        $format = $outlet->print_date_format ?? null ?: 'd/m/Y';
        $invoice = self::formatPrintDate($at, $format, (int) ($outlet->print_invoice_date_offset ?? 0));

        return [
            'invoice' => $invoice,
            'ship' => self::formatPrintDate($at, $format, (int) ($outlet->print_ship_date_offset ?? 0)),
            'sign' => $invoice, // tanggal tanda tangan ikut Tanggal Invoice
        ];
    }

    /** Tanggal untuk print: geser hari lalu format dengan bulan bahasa Indonesia. */
    public static function formatPrintDate(?Carbon $date, ?string $format, int $offset = 0): string
    {
        if (! $date) {
            return '-';
        }
        $d = self::shiftDate($date, $offset);
        $format = array_key_exists((string) $format, self::DATE_FORMATS) ? $format : 'd/m/Y';

        return match ($format) {
            'j F Y' => $d->day.' '.self::MONTHS_LONG[$d->month - 1].' '.$d->year,
            'd M Y' => $d->format('d').' '.self::MONTHS_SHORT[$d->month - 1].' '.$d->year,
            default => $d->format($format),
        };
    }
}
