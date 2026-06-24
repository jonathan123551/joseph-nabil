<?php

namespace Database\Seeders;

use App\Models\Theater;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AzbetElNakhlTheaterSeeder extends Seeder
{
    public function run(): void
    {
        $theater = Theater::updateOrCreate(
            ['slug' => Theater::SLUG_AZBET_EL_NAKHL],
            ['name' => 'مسرح عزبة النخل']
        );

        // Clear existing seats for this theater to avoid ghost seats
        DB::table('seats')->where('theater_id', $theater->id)->delete();

        $now = now();
        $rows_to_insert = [];

        $hallRows = $this->hallLayout();
        foreach ($hallRows as $row) {
            foreach (['left', 'right'] as $side) {
                $numbers = $row[$side] ?? [];
                foreach ($numbers as $i => $seatNumber) {
                    $rows_to_insert[] = [
                        'theater_id' => $theater->id,
                        'section' => Theater::SECTION_HALL,
                        'row_letter' => $row['row'],
                        'seat_number' => $seatNumber,
                        'group_side' => $side,
                        'display_order' => $i,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        $balconyRows = $this->balconyLayout();
        foreach ($balconyRows as $row) {
            foreach (['left', 'right'] as $side) {
                $numbers = $row[$side] ?? [];
                foreach ($numbers as $i => $seatNumber) {
                    $rows_to_insert[] = [
                        'theater_id' => $theater->id,
                        'section' => Theater::SECTION_BALCONY,
                        'row_letter' => $row['row'],
                        'seat_number' => $seatNumber,
                        'group_side' => $side,
                        'display_order' => $i,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($rows_to_insert, 200) as $chunk) {
            DB::table('seats')->insert($chunk);
        }
    }

    private function hallLayout(): array
    {
        $rows = [];
        $rowLetters = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O'];
        foreach ($rowLetters as $letter) {
            $rows[] = [
                'row' => $letter,
                // Left side: 1 to 11
                'left' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11],
                // Right side: 12 to 22
                'right' => [12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22],
            ];
        }
        return $rows;
    }

    private function balconyLayout(): array
    {
        $rows = [];
        $rowLetters = ['P','Q','R','S','T','U','V','W','X','Y','Z','AA','AB','AC','AD','AE','AF','AG','AH'];
        foreach ($rowLetters as $letter) {
            $rows[] = [
                'row' => $letter,
                // Left side: 1 to 6
                'left' => [1, 2, 3, 4, 5, 6],
                // Right side: 7 to 12
                'right' => [7, 8, 9, 10, 11, 12],
            ];
        }
        return $rows;
    }
}
