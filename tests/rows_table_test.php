<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_moodlereader;

use mod_moodlereader\local\report\rows_table;

/**
 * Tests for the sortable table of prepared rows.
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_moodlereader\local\report\rows_table::class)]
final class rows_table_test extends \advanced_testcase {
    /**
     * Numbers sort as numbers, text by the language's order, and equal rows keep their order.
     *
     * @return void
     */
    public function test_order_and_html(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/mod/moodlereader/view.php', ['id' => 1]);
        $rows = [];
        foreach ([['banana', 900], ['Cherry', 12000], ['apple', 3000], ['date', 900]] as [$name, $words]) {
            $rows[] = ['cells' => ['name' => $name, 'words' => number_format($words), 'actions' => 'Go'],
                'sort' => ['name' => $name, 'words' => $words]];
        }
        $make = fn(int $id, ?string $default, int $order) => new rows_table(
            'test',
            $id,
            new \moodle_url('/mod/moodlereader/view.php', ['id' => 1]),
            ['name' => 'Name', 'words' => 'Words', 'actions' => ''],
            ['actions'],
            $default,
            $order
        );
        $names = fn(array $rows) => array_map(fn($row) => $row['cells']['name'], $rows);

        $this->assertSame(['banana', 'Cherry', 'apple', 'date'], $names($make(1, null, SORT_ASC)->sort_rows($rows)));
        $this->assertSame(['apple', 'banana', 'Cherry', 'date'], $names($make(2, 'name', SORT_ASC)->sort_rows($rows)));
        $this->assertSame(['banana', 'date', 'apple', 'Cherry'], $names($make(3, 'words', SORT_ASC)->sort_rows($rows)));
        $this->assertSame(['Cherry', 'apple', 'banana', 'date'], $names($make(4, 'words', SORT_DESC)->sort_rows($rows)));

        $html = $make(5, 'words', SORT_DESC)->rows_html($rows);
        $this->assertStringContainsString('tsort=words', $html);
        $this->assertStringNotContainsString('tsort=actions', $html);
        $this->assertStringNotContainsString('emptyrow', $html);
        $this->assertLessThan(strpos($html, 'banana'), strpos($html, 'Cherry'));
    }
}
