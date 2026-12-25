<?php

namespace Database\Factories;

use App\Models\SalesRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesRecord>
 */
class SalesRecordFactory extends Factory
{
    protected $model = SalesRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = fake()->dateTimeBetween('-30 days', 'now');
        $tanggal = $date->format('Y-m-d');
        $hargaJual = fake()->numberBetween(50000, 500000);
        $pajak = (int) round($hargaJual * 0.11);
        $revExPpn = $hargaJual - $pajak;
        $hpp = (int) round($hargaJual * 0.7);
        $totalHppInPpn = (int) round($hpp * 1.11);
        $marginInPpn = $hargaJual - $totalHppInPpn;
        $marginExPpn = $revExPpn - $hpp;

        $kodeProduk = 'PRD-' . fake()->numerify('###');
        $amount = (string) fake()->numberBetween(1, 20);

        return [
            'Tanggal' => $tanggal,
            'ORG_CODE' => fake()->randomElement(['JKT', 'BDG', 'SBY']),
            'NAMA_CUSTOMER' => 'PT ' . fake()->company(),
            'KODE_PRODUK' => $kodeProduk,
            'AMMOUNT' => $amount,
            'HARGA_JUAL' => (string) $hargaJual,
            'TRX' => (string) fake()->numberBetween(1, 5),
            'TYPE_MITRA' => fake()->randomElement(['AD', 'RS', 'MD']),
            'AMMOUNT_FIX' => $amount,
            'PRODUK_FIX' => $kodeProduk,
            'BUCKET_NAME' => 'BUCKET-' . fake()->randomElement(['A', 'B', 'C']),
            'Type_Produk' => fake()->randomElement(['Pulsa', 'Data', 'Voucher']),
            'TYPE_BISNIS' => fake()->randomElement(['B2B', 'B2C']),
            'REV_INPPN' => (string) $hargaJual,
            'PAJAK' => (string) $pajak,
            'REV_EXPPN' => (string) $revExPpn,
            'HPP' => (string) $hpp,
            'TOTAL_HPP_INPPN' => (string) $totalHppInPpn,
            'TOTAL_HPP_EXPPN' => (string) $hpp,
            'Margin_INPPN' => (string) $marginInPpn,
            'Margin_EXPPN' => (string) $marginExPpn,
            'Hari' => $date->format('l'),
            'Bulan' => $date->format('F'),
            'KET_PROD' => fake()->sentence(3),
        ];
    }

    public function forOrg(string $orgCode): static
    {
        return $this->state(fn () => ['ORG_CODE' => $orgCode]);
    }

    public function forCustomer(string $customerName): static
    {
        return $this->state(fn () => ['NAMA_CUSTOMER' => $customerName]);
    }

    public function onDate(string $date): static
    {
        return $this->state(fn () => ['Tanggal' => $date]);
    }

    public function withFinancials(
        string|int|float $hargaJual,
        string|int|float $hpp,
        string|int|float $marginInPpn,
        string|int|float $marginExPpn,
    ): static {
        return $this->state(fn () => [
            'HARGA_JUAL' => (string) $hargaJual,
            'HPP' => (string) $hpp,
            'TOTAL_HPP_INPPN' => (string) $hpp,
            'TOTAL_HPP_EXPPN' => (string) $hpp,
            'Margin_INPPN' => (string) $marginInPpn,
            'Margin_EXPPN' => (string) $marginExPpn,
        ]);
    }

    public function deleted(string $reason = 'salah_ketik', ?CarbonInterface $deletedAt = null): static
    {
        return $this->state(fn () => [
            'deleted_reason' => $reason,
            'deleted_at' => $deletedAt ?? now(),
        ]);
    }
}
