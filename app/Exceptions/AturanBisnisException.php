<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar saat sebuah proses melanggar aturan bisnis (bukan kesalahan teknis).
 * Pesannya aman ditampilkan langsung ke pengguna. Kesalahan lain (database, dsb.)
 * ditangani terpisah: dicatat lewat report() dan pengguna hanya melihat pesan umum.
 */
class AturanBisnisException extends RuntimeException
{
}