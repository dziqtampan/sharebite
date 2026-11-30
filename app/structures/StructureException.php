<?php
declare(strict_types=1);

/**
 * Dilempar ketika operasi struktur data tidak valid,
 * misalnya stack underflow, queue kosong, ID duplikat, atau node tidak ditemukan.
 */
class StructureException extends RuntimeException
{
}
