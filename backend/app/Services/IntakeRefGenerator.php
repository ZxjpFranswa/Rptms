<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class IntakeRefGenerator
{
    public function next(): string
    {
        $year = (int) date('Y');

        return DB::transaction(function () use ($year) {
            DB::table('applications_intake_seq')->insertOrIgnore([
                'year' => $year,
                'last_seq' => 0,
            ]);

            $row = DB::table('applications_intake_seq')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $next = ((int) ($row->last_seq ?? 0)) + 1;
            DB::table('applications_intake_seq')
                ->where('year', $year)
                ->update(['last_seq' => $next]);

            return sprintf('INT-%d-%04d', $year, $next);
        });
    }
}
