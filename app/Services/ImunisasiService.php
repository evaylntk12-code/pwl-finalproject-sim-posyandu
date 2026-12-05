<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Immunization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Business logic imunisasi yang menyentuh lebih dari satu baris data.
 * Dipisah dari controller supaya controller tetap pendek dan aturannya mudah diuji.
 */
class ImunisasiService
{
    /**
     * Tandai imunisasi Selesai (Terjadwal -> Selesai).
     * Bila "Imunisasi Berikutnya" diisi, jadwal berikutnya dibuat otomatis (Terjadwal).
     *
     * Semua perubahan ada dalam SATU transaction: status berubah dan jadwal berikutnya terbentuk
     * bersama-sama, atau tidak sama sekali. Kalau pembuatan jadwal berikutnya gagal,
     * perubahan status ikut dibatalkan (rollback).
     *
     * @return array{imunisasi: Immunization, berikutnya: ?Immunization, sudahAda: bool}
     *
     * @throws AturanBisnisException bila aturan bisnis dilanggar
     */
    public function selesaikan(Immunization $imunisasi, User $pelaku): array
    {
        return DB::transaction(function () use ($imunisasi, $pelaku) {
            // Baca ulang sambil mengunci baris, supaya dua permintaan bersamaan
            // (misalnya klik ganda) tidak sama-sama lolos pemeriksaan status.
            $terkini = Immunization::whereKey($imunisasi->getKey())->lockForUpdate()->firstOrFail();

            // Aturan 1: hanya status Terjadwal yang boleh menjadi Selesai
            if ($terkini->status !== 'Terjadwal') {
                throw new AturanBisnisException('Imunisasi ini sudah selesai.');
            }

            // Aturan 2: tidak boleh ditandai selesai sebelum tanggalnya tiba
            if ($terkini->immunization_date->greaterThan(today())) {
                throw new AturanBisnisException(
                    'Imunisasi belum bisa ditandai selesai sebelum tanggalnya ('
                    . $terkini->immunization_date->format('d-m-Y') . ').'
                );
            }

            // Perubahan 1: status menjadi Selesai
            $terkini->update(['status' => 'Selesai']);

            // Perubahan 2: jadwal berikutnya (hanya bila tanggalnya diisi)
            $berikutnya = null;
            $sudahAda   = false;

            if ($terkini->next_date) {
                // Aturan 3: jadwal yang sama (balita, vaksin, tanggal) tidak dibuat dua kali
                $sudahAda = Immunization::where('toddler_id', $terkini->toddler_id)
                    ->where('vaccine_type', $terkini->vaccine_type)
                    ->whereDate('immunization_date', $terkini->next_date)
                    ->exists();

                if (! $sudahAda) {
                    $berikutnya = Immunization::create([
                        'toddler_id'        => $terkini->toddler_id,
                        'user_id'           => $pelaku->id,
                        'vaccine_type'      => $terkini->vaccine_type,
                        'immunization_date' => $terkini->next_date,
                        'status'            => 'Terjadwal',
                    ]);
                }
            }

            return ['imunisasi' => $terkini, 'berikutnya' => $berikutnya, 'sudahAda' => $sudahAda];
        });
    }
}