<?php

namespace Tests\Unit;

use App\Services\BiometricPdfParser;
use Tests\TestCase;

class DtrPdfParserTest extends TestCase
{
    public function test_admin_parser_reads_civil_service_form_48_rows(): void
    {
        $records = $this->parse(<<<'TEXT'
Abante, Marciano C
For the month of
September 2026
7:36 am 5:30 pm 1 7:36 am 5:30 pm1
5:26 pm 4 5:26 pm4 8 8
8:06 am 4:49 pm 6:47 pm 17 8:06 am 4:49 pm17 6:47 pm 3911
TEXT
        );

        $this->assertSame([
            [
                'employee_id' => '',
                'name' => 'Abante, Marciano C',
                'date' => '2026-09-01',
                'time_in' => '07:36',
                'time_out' => '17:30',
            ],
            [
                'employee_id' => '',
                'name' => 'Abante, Marciano C',
                'date' => '2026-09-04',
                'time_in' => '17:26',
                'time_out' => null,
            ],
            [
                'employee_id' => '',
                'name' => 'Abante, Marciano C',
                'date' => '2026-09-17',
                'time_in' => '08:06',
                'time_out' => '18:47',
            ],
        ], $records);
    }

    public function test_hr_parser_reads_same_civil_service_format(): void
    {
        $records = $this->parse(<<<'TEXT'
Santos, Ana Maria
For the month of
September 2026
8:00 am 5:00 pm 1 8:00 am 5:00 pm1
8:15 am 12:00 pm 2 8:15 am 12:00 pm2
TEXT
        );

        $this->assertCount(2, $records);
        $this->assertSame('2026-09-02', $records[1]['date']);
        $this->assertSame('08:15', $records[1]['time_in']);
        $this->assertSame('12:00', $records[1]['time_out']);
    }

    public function test_parser_reads_asp_daily_time_record_with_duplicate_copies(): void
    {
        $result = app(BiometricPdfParser::class)->parseText(<<<'TEXT'
NU LIPA
Maala, Emmanuel PName :
DAILY TIME RECORD
Department :
ASP
From : 11/1/26 To : 11/30/26
UTOut 2In 2Out 1In 1DaysDate
4:42 pm9 - Nov 7:26 amMon 0.43 0.70 4:42 pm9 - Nov 7:26 amMon 0.43 0.70
7:27 am10 - NovTue 8.00 7:27 am10 - NovTue 8.00
Maala, Emmanuel PName :
DAILY TIME RECORD
Department :
ASP
From : 11/1/26 To : 11/30/26
4:42 pm9 - Nov 7:26 amMon 0.43 0.70
TEXT
        );

        $this->assertSame('asp_daily_time_record', $result['format']);
        $this->assertSame([
            [
                'employee_id' => '',
                'name' => 'Maala, Emmanuel P',
                'date' => '2026-11-09',
                'time_in' => '07:26',
                'time_out' => '16:42',
            ],
            [
                'employee_id' => '',
                'name' => 'Maala, Emmanuel P',
                'date' => '2026-11-10',
                'time_in' => '07:27',
                'time_out' => null,
            ],
        ], $result['records']);
    }

    private function parse(string $text): array
    {
        return app(BiometricPdfParser::class)->parseText($text)['records'];
    }
}
