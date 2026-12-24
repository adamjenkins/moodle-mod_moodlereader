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

namespace mod_moodlereader\local\report;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * A table of prepared rows with core's sortable column headings.
 *
 * For the lists whose rows are built in PHP. The chosen order is kept by core for the session, as in every
 * flexible_table. A list cut off at a limit is sorted in its query instead, with {@see self::get_sort_columns()}.
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rows_table extends \flexible_table {
    /**
     * Build the table, ready for rows.
     *
     * @param string $name Short name of the list; also its CSS class, mod-moodlereader-(name).
     * @param int $ownerid The course module (or course) the list belongs to: the order is remembered for each.
     * @param \moodle_url $baseurl The page, with everything needed to show the same list again.
     * @param string[] $columns Column name => heading. "fullname" sorts by the parts of the name.
     * @param string[] $nosort Columns that hold no data to sort by.
     * @param string|null $default The column sorted by at first; null keeps the rows' own order.
     * @param int $order SORT_ASC or SORT_DESC, for the default column.
     */
    public function __construct(
        string $name,
        int $ownerid,
        \moodle_url $baseurl,
        array $columns,
        array $nosort = [],
        ?string $default = null,
        int $order = SORT_ASC
    ) {
        parent::__construct("mod-moodlereader-$name-$ownerid");
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl($baseurl);
        $this->collapsible(false);
        $this->sortable(true, $default, $order);
        foreach ($nosort as $column) {
            $this->no_sorting($column);
        }
        $this->set_attribute('class', "generaltable mod-moodlereader-$name");
        $this->setup();
    }

    /**
     * The values a "fullname" column sorts by.
     *
     * @param \stdClass $user With the name fields.
     * @return string[]
     */
    public static function name_values(\stdClass $user): array {
        $fields = array_flip(\core_user\fields::get_name_fields());
        return array_map('strval', array_intersect_key((array) $user, $fields));
    }

    /**
     * Put rows in the order the user chose. Rows that compare equal keep the order they came in.
     *
     * @param array[] $rows Each with 'cells' (column => HTML) and 'sort' (column => string or number).
     * @return array[]
     */
    public function sort_rows(array $rows): array {
        $rows = array_values($rows);
        $order = $this->get_sort_columns();
        $ranks = [];
        foreach (array_keys($order) as $column) {
            $ranks[$column] = self::ranks(array_map(fn($row) => $row['sort'][$column] ?? '', $rows));
        }
        $keys = array_keys($rows);
        usort($keys, function (int $a, int $b) use ($order, $ranks): int {
            foreach ($order as $column => $direction) {
                $result = $ranks[$column][$a] <=> $ranks[$column][$b];
                if ($result !== 0) {
                    return (int) $direction === SORT_ASC ? $result : -$result;
                }
            }
            return 0;
        });
        return array_map(fn(int $key) => $rows[$key], $keys);
    }

    /**
     * Comparable values: numbers as they are, text by its place in the order of the user's language.
     *
     * @param array $values
     * @return array With the same keys.
     */
    protected static function ranks(array $values): array {
        if (!array_filter($values, 'is_string')) {
            return $values;
        }
        $values = array_map('strval', $values);
        $distinct = array_unique($values);
        \core_collator::asort($distinct);
        $places = array_flip(array_values($distinct));
        return array_map(fn(string $value) => $places[$value], $values);
    }

    /**
     * The whole table as HTML.
     *
     * @param array[] $rows See {@see self::sort_rows()}.
     * @param bool $sorted The rows already come in the chosen order, from the query.
     * @return string
     */
    public function rows_html(array $rows, bool $sorted = false): string {
        // All rows on one page, with none added to fill it up.
        $this->pagesize = count($rows);
        ob_start();
        foreach ($sorted ? $rows : $this->sort_rows($rows) as $row) {
            $this->add_data_keyed($row['cells']);
        }
        $this->finish_output();
        return ob_get_clean();
    }
}
