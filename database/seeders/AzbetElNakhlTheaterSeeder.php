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

        $now = now();
        $rows_to_upsert = [];

        $hallRows = $this->hallLayout();
        foreach ($hallRows as $row) {
            foreach (['left', 'right'] as $side) {
                $numbers = $row[$side] ?? [];
                foreach ($numbers as $i => $seatNumber) {
                    $rows_to_upsert[] = [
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
                    $rows_to_upsert[] = [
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

        $rows_to_upsert = Collection::make($rows_to_upsert)
            ->unique(fn ($r) => $r['theater_id'].'|'.$r['section'].'|'.$r['row_letter'].'|'.$r['seat_number'])
            ->values()
            ->all();

        foreach (array_chunk($rows_to_upsert, 200) as $chunk) {
            DB::table('seats')->upsert(
                $chunk,
                ['theater_id', 'section', 'row_letter', 'seat_number'],
                ['group_side', 'display_order', 'updated_at']
            );
        }
    }

    private function hallLayout(): array
    {
        $rows = [];
        $rowLetters = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O'];
        foreach ($rowLetters as $letter) {
            $rows[] = [
                'row' => $letter,
                'left' => [21, 19, 17, 15, 13, 11, 9, 7, 5, 3, 1],
                'right' => [2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22],
            ];
        }
        return $rows;
    }

    private function balconyLayout(): array
    {
        $rows = [];
        $rowLetters = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q'];
        foreach ($rowLetters as $letter) {
            $rows[] = [
                'row' => $letter,
                'left' => [11, 9, 7, 5, 3, 1],
                'right' => [2, 4, 6, 8, 10, 12],
            ];
        }
        return $rows;
    }
}
