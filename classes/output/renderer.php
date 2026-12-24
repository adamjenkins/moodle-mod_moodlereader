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

namespace mod_moodlereader\output;

use html_table;
use html_writer;
use moodle_url;
use stdClass;
use mod_moodlereader\local\booklanguage;
use mod_moodlereader\local\reader;
use mod_moodlereader\local\report\rows_table;

/**
 * Renderer for mod_moodlereader.
 *
 * All dynamic values are escaped at the point of output (s()/format_string()).
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * Genre codes used by mreader.org mapped to their display labels.
     *
     * @var string[]
     */
    const GENRES = [
        'ad' => 'Adventure', 'an' => 'Animals', 'bi' => 'Biography', 'bu' => 'Business',
        'ch' => "Children's literature", 'cl' => 'Classics', 'co' => 'Comedy', 'cu' => 'Culture',
        'fa' => 'Fantasy', 'ge' => 'Geography / Environment', 'gr' => 'Graphic novel',
        'hf' => 'Historical fiction', 'hi' => 'Historical', 'ho' => 'Horror', 'hu' => 'Human interest',
        'li' => 'Literature in translation', 'mo' => 'Movies', 'mu' => 'Murder mystery',
        'pu' => 'Puzzle', 'ro' => 'Romance', 'sc' => 'Science fiction', 'sh' => 'Short stories',
        'sp' => 'Sports', 'te' => 'Technology & science', 'th' => 'Thriller',
        'yc' => 'Young children', 'yo' => 'Young life / adventure',
    ];

    /**
     * The teacher messages currently visible to a user.
     *
     * @param reader $reader
     * @param int $userid
     * @return string HTML.
     */
    public function messages(reader $reader, int $userid): string {
        $messages = \mod_moodlereader\local\message::for_user($reader->get_instance()->id, $userid);
        if (!$messages) {
            return '';
        }
        $out = '';
        foreach ($messages as $message) {
            // The stored HTML is sanitised by format_text() on output.
            $body = format_text(
                $message->messagetext,
                $message->messageformat,
                ['context' => $reader->get_context()]
            );
            $out .= $this->output->notification($body, 'info', false);
        }
        return html_writer::div($out, 'mod-moodlereader-messages mb-3');
    }

    /**
     * The words counted so far for a user (each passed book once, honouring ignoredate).
     *
     * @param reader $reader
     * @param int $userid
     * @return int
     */
    protected function words_read(reader $reader, int $userid): int {
        global $DB;
        $instance = $reader->get_instance();
        $countfield = empty($instance->wordsorpoints) ? 'b.words' : 'b.points';
        return (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(bookcount), 0) FROM (
                SELECT MAX($countfield) AS bookcount
                  FROM {moodlereader_attempts} a
                  JOIN {moodlereader_books} b ON b.id = a.bookid
                 WHERE a.readerid = :readerid AND a.userid = :userid
                       AND (a.passed = 1 OR a.credit = 1) AND a.deleted = 0 AND a.cheated = 0
                       AND a.timefinish >= :ignoredate
              GROUP BY a.bookid) perbook",
            ['readerid' => $instance->id, 'userid' => $userid, 'ignoredate' => $instance->ignoredate]
        );
    }

    /**
     * A student's reading page: messages, progress, level, books read, report, records and the book search.
     *
     * The same page serves the student (quiz buttons) and a teacher looking at a student's page
     * without logging in as them (badges saying whether that student can take each quiz).
     *
     * @param reader $reader
     * @param stdClass $user Whose page it is.
     * @param bool $teacherview A teacher is looking: badges instead of buttons, and the whole catalogue searched.
     * @return string HTML.
     */
    public function reading_page(reader $reader, stdClass $user, bool $teacherview): string {
        $instance = $reader->get_instance();
        $cmid = $reader->get_cm()->id;
        $userid = (int) $user->id;
        $out = $this->messages($reader, $userid);
        // Each section is shown only when the teacher has enabled it (Appearance settings).
        if (!empty($instance->showprogressbar)) {
            $out .= $this->progress($reader, $userid);
        }
        // A move up is told once, to the student themself (a teacher's look leaves it for them).
        $promotion = $teacherview ? null : \mod_moodlereader\local\levels::take_promotion_notice($reader, $userid);
        if ($promotion && !empty($instance->levelcheck)) {
            $out .= $this->promotion_notice($promotion);
        }
        if (!empty($instance->showlevel)) {
            $out .= $this->level_panel($reader, $userid);
        }
        if (!empty($instance->showbooksread)) {
            $out .= $this->books_read($reader, $userid);
        }
        if (!empty($instance->showreport)) {
            $out .= $this->reading_report($reader, $userid, fullname($user));
        }
        $recordsparams = ['id' => $cmid] + ($teacherview ? ['userid' => $userid] : []);
        $recordsurl = new moodle_url('/mod/moodlereader/records.php', $recordsparams);
        $out .= html_writer::div(
            html_writer::link(
                $recordsurl,
                get_string($teacherview ? 'theirrecords' : 'myrecords', 'mod_moodlereader'),
                ['class' => 'btn btn-outline-secondary btn-sm']
            ),
            'mod-moodlereader-recordslink mb-3'
        );

        // The book search. A student only ever sees books they may take; a teacher sees every
        // book of the activity with whether this student may take it, and why not.
        // Wait times by the student's reading level: say when the next quiz may start.
        if (
            !$teacherview && (int) ($instance->waitlevel ?? 0) === \mod_moodlereader\local\waits::BY_STUDENT
                && !\mod_moodlereader\local\waits::exempt($reader)
        ) {
            $until = \mod_moodlereader\local\waits::until($reader, $userid);
            if ($until > 0) {
                $out .= $this->output->notification(
                    s(\mod_moodlereader\local\waits::message($until)),
                    \core\output\notification::NOTIFY_INFO,
                    false
                );
            }
        }
        if (!empty($instance->showsearch)) {
            [$filters, $searched, $hasfilter] = reader::request_search_filters(
                $reader->search_languages($userid, $teacherview)
            );
            $action = $teacherview
                ? new moodle_url('/mod/moodlereader/student.php', ['id' => $cmid, 'userid' => $userid])
                : new moodle_url('/mod/moodlereader/view.php', ['id' => $cmid]);
            $out .= $this->search_form($reader, $userid, $filters, $action, $teacherview);
            if ($searched) {
                $limit = $hasfilter ? 200 : 50;
                $total = 0;
                $table = $this->search_table($reader, $action, $filters);
                $sort = $table->get_sort_columns();
                if ($teacherview) {
                    $books = $reader->search_catalogue($filters, $limit, $total, $sort);
                    $eligibility = new \mod_moodlereader\local\eligibility($reader, $userid);
                    $out .= $this->search_results($reader, $books, $total, $limit, $eligibility, $table);
                } else {
                    $books = $reader->search_books($userid, $filters, $limit, $total, $sort);
                    $out .= $this->search_results($reader, $books, $total, $limit, null, $table);
                }
            }
        }
        return $out;
    }

    /**
     * The reading-progress panel for a user.
     *
     * @param reader $reader
     * @param int $userid
     * @return string HTML.
     */
    public function progress(reader $reader, int $userid): string {
        $instance = $reader->get_instance();
        $goal = $reader->get_goal($userid);
        $total = $this->words_read($reader, $userid);
        if ($goal <= 0) {
            return '';
        }
        return \mod_moodlereader\local\progressbar::render(
            $total,
            $goal,
            !empty($instance->wordsorpoints),
            !empty($instance->extraprogressbar)
        );
    }

    /**
     * The student has moved up a level: their old and new level side by side, once.
     *
     * @param stdClass $promotion from and to, from {@see \mod_moodlereader\local\levels::take_promotion_notice()}.
     * @return string HTML.
     */
    public function promotion_notice(stdClass $promotion): string {
        $str = fn(string $key, $a = null) => get_string($key, 'mod_moodlereader', $a);
        $box = fn(int $level, string $class) => html_writer::div(
            html_writer::div(s($str('levelword')), 'mr-promo-word small') .
                html_writer::div(s((string) $level), 'mr-promo-number'),
            'mr-promo-level ' . $class
        );
        $graphic = html_writer::div(
            $box($promotion->from, 'mr-promo-from') .
                html_writer::div($this->output->pix_icon('t/right', ''), 'mr-promo-arrow') .
                $box($promotion->to, 'mr-promo-to'),
            'mr-promo-graphic',
            ['aria-hidden' => 'true']
        );
        $text = html_writer::div(
            html_writer::tag('strong', s($str('promotedtitle'))) .
                html_writer::div(s($str('promotedtext', $promotion))),
            'mr-promo-text'
        );
        return html_writer::div($graphic . $text, 'alert alert-success mr-promo d-flex flex-wrap align-items-center mb-3', [
            'role' => 'status',
        ]);
    }

    /**
     * The user's current reading-level information.
     *
     * @param reader $reader
     * @param int $userid
     * @return string HTML.
     */
    public function level_panel(reader $reader, int $userid): string {
        if (empty($reader->get_instance()->levelcheck)) {
            $note = get_string('alllevelsavailable', 'mod_moodlereader');
            return html_writer::div(s($note), 'mod-moodlereader-level text-muted mb-3');
        }
        $status = \mod_moodlereader\local\levels::status($reader, $userid);
        $str = fn(string $key, $a = null) => get_string($key, 'mod_moodlereader', $a);

        $out = $this->output->heading(s($str('yourcurrentlevel', $status->level)), 3, 'h4');
        if ($status->remainingtopromotion !== null) {
            $summary = $str('levelpromotion', ['n' => $status->remainingtopromotion, 'level' => $status->level,
                'next' => $status->level + 1]);
        } else if ($status->attop) {
            $summary = $str('leveltop', $status->level);
        } else if (!$status->allowpromotion) {
            $summary = $str('levelfixed', $status->level);
        } else {
            $summary = $str('levelnopromotion', $status->level);
        }
        $out .= html_writer::tag('p', s($summary));

        // One column per level the student may read at, one square per book that level allows,
        // filled for each book passed there since the last promotion (as on mreader.org).
        $columns = '';
        foreach ($status->columns as $col) {
            $label = $str(
                'levelcolumn_' . ['-1' => 'below', '0' => 'own', '1' => 'above'][(string) $col->relation],
                $col->level
            );
            if ($col->quota === \mod_moodlereader\local\levels::UNLIMITED) {
                $squares = html_writer::div(s($str('levelunlimited')), 'mr-level-any');
                $sr = $str('levelcolumn_unlimited', $col->level);
            } else {
                $squares = '';
                for ($i = 1; $i <= $col->quota; $i++) {
                    $squares .= html_writer::span('', 'mr-level-square' . ($i <= $col->used ? ' mr-level-done' : ''));
                }
                $sr = $str('levelcolumn_counts', ['level' => $col->level, 'used' => min($col->used, $col->quota),
                    'quota' => $col->quota, 'left' => $col->remaining]);
            }
            $caption = $col->quota === \mod_moodlereader\local\levels::UNLIMITED ? ''
                : $str('levelleft', ['left' => $col->remaining, 'quota' => $col->quota]);
            $columns .= html_writer::div(
                html_writer::div($squares, 'mr-level-squares', ['aria-hidden' => 'true']) .
                html_writer::div(s($label), 'mr-level-label') .
                html_writer::div(s($caption), 'mr-level-caption small', ['aria-hidden' => 'true']) .
                html_writer::span(s($sr), 'accesshide'),
                'mr-level-col' . ($col->relation === 0 ? ' mr-level-own' : '')
            );
        }
        $out .= html_writer::div($columns, 'mr-level-grid');
        return html_writer::div($out, 'mod-moodlereader-level mb-3');
    }

    /**
     * A single book-cover image (served, and lazily cached, by cover.php).
     *
     * @param reader $reader
     * @param stdClass $book
     * @param int $width
     * @param int $height
     * @return string HTML.
     */
    public function book_cover(reader $reader, stdClass $book, int $width = 100, int $height = 150): string {
        return html_writer::empty_tag('img', [
            'src'     => $reader->cover_url($book->id)->out(false),
            'alt'     => format_string($book->name),
            'title'   => format_string($book->name),
            'width'   => $width,
            'height'  => $height,
            'loading' => 'lazy',
            'class'   => 'mod-moodlereader-cover m-1',
        ]);
    }

    /**
     * The covers of the books a user has passed, split into this term and earlier.
     *
     * @param reader $reader
     * @param int $userid
     * @return string HTML.
     */
    public function books_read(reader $reader, int $userid): string {
        global $DB;
        $instance = $reader->get_instance();
        $rows = $DB->get_records_sql(
            "SELECT a.id, a.timefinish, b.id AS bookid, b.name
               FROM {moodlereader_attempts} a
               JOIN {moodlereader_books} b ON b.id = a.bookid
              WHERE a.readerid = :readerid AND a.userid = :userid
                    AND (a.passed = 1 OR a.credit = 1) AND a.deleted = 0 AND a.cheated = 0
           ORDER BY a.timefinish ASC",
            ['readerid' => $instance->id, 'userid' => $userid]
        );
        if (!$rows) {
            return '';
        }

        $thisterm = '';
        $previous = '';
        $seen = [];
        foreach ($rows as $row) {
            if (isset($seen[$row->bookid])) {
                continue;
            }
            $seen[$row->bookid] = true;
            $cover = $this->book_cover($reader, (object) ['id' => $row->bookid, 'name' => $row->name]);
            if ($row->timefinish >= $instance->ignoredate) {
                $thisterm .= $cover;
            } else {
                $previous .= $cover;
            }
        }

        $out = '';
        if ($thisterm !== '') {
            $out .= $this->output->heading(get_string('booksreadthisterm', 'mod_moodlereader'), 4);
            $out .= html_writer::div($thisterm, 'mod-moodlereader-covers d-flex flex-wrap mb-3');
        }
        if ($previous !== '') {
            $out .= $this->output->heading(get_string('booksreadpreviousterms', 'mod_moodlereader'), 4);
            $out .= html_writer::div($previous, 'mod-moodlereader-covers d-flex flex-wrap mb-3');
        }
        return $out;
    }

    /**
     * The reading report: this term's finished attempts with a running total.
     *
     * @param reader $reader
     * @param int $userid
     * @param string $fullname The reader's full name for the heading.
     * @return string HTML.
     */
    public function reading_report(reader $reader, int $userid, string $fullname): string {
        global $DB;
        $instance = $reader->get_instance();
        $attempts = $DB->get_records_sql(
            "SELECT a.id, a.passed, a.credit, a.cheated, a.percentgrade, a.timefinish,
                    b.name AS bookname, b.series, b.difficulty, b.words
               FROM {moodlereader_attempts} a
               JOIN {moodlereader_books} b ON b.id = a.bookid
              WHERE a.readerid = :readerid AND a.userid = :userid
                    AND a.deleted = 0 AND a.state = 'finished' AND a.timefinish >= :ignoredate
           ORDER BY a.timefinish ASC, a.id ASC",
            ['readerid' => $instance->id, 'userid' => $userid, 'ignoredate' => $instance->ignoredate]
        );
        if (!$attempts) {
            return '';
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable mod-moodlereader-report';
        $table->head = [
            get_string('date'),
            get_string('book', 'mod_moodlereader'),
            get_string('series', 'mod_moodlereader'),
            get_string('readinglevel', 'mod_moodlereader'),
            get_string('result', 'mod_moodlereader'),
            get_string('words', 'mod_moodlereader'),
            get_string('runningtotal', 'mod_moodlereader'),
        ];
        $table->align = ['left', 'left', 'left', 'center', 'center', 'right', 'right'];

        $running = 0;
        foreach ($attempts as $a) {
            $counts = ($a->passed || $a->credit) && !$a->cheated;
            if ($counts) {
                $running += (int) $a->words;
            }
            $result = \mod_moodlereader\local\report\report::result_label($a, false);
            $table->data[] = [
                $a->timefinish ? userdate($a->timefinish, get_string('strftimedate', 'langconfig')) : '-',
                format_string($a->bookname),
                s($a->series),
                s((int) $a->difficulty),
                $result,
                $counts ? s(number_format((int) $a->words)) : '',
                s(number_format($running)),
            ];
        }

        $out = $this->output->heading(get_string('readingreportfor', 'mod_moodlereader', $fullname), 4);
        $out .= html_writer::div(html_writer::table($table), 'table-responsive');
        return $out;
    }

    /**
     * The search form for finding a book to attempt.
     *
     * @param reader $reader
     * @param int $userid
     * @param array $filters Current filter values (name, publisher, series, genre, difficulty, language).
     * @param moodle_url|null $action Where the form goes (default: the activity page).
     * @param bool $catalogue Offer the menus of the whole activity catalogue, not only of the
     *     books this user may take (for a teacher's view of a student's page).
     * @return string HTML.
     */
    public function search_form(
        reader $reader,
        int $userid,
        array $filters,
        ?moodle_url $action = null,
        bool $catalogue = false
    ): string {
        $cmid = $reader->get_cm()->id;
        $action = $action ?? new moodle_url('/mod/moodlereader/view.php', ['id' => $cmid]);
        $menus = $catalogue ? $reader->catalogue_menus() : [
            'publishers' => $reader->available_publishers($userid),
            'difficulties' => $reader->available_difficulties($userid),
            'languages' => $reader->available_languages($userid),
        ];

        // Publisher select, from the books currently available to this user.
        // Option labels are not escaped by html_writer::select(), so stored values get s().
        $publishers = ['' => get_string('allpublishers', 'mod_moodlereader')];
        foreach ($menus['publishers'] as $name => $count) {
            $label = ($name === '' ? get_string('nopublisher', 'mod_moodlereader') : $name) . " ($count)";
            $publishers[$name] = s($label);
        }

        // Genre select.
        $genres = ['' => get_string('anygenre', 'mod_moodlereader')] + self::GENRES;

        // Reading-level select, from the levels present in the available books
        // ('-1' is the "any level" sentinel so difficulty 0 stays selectable).
        $levels = ['-1' => get_string('anylevel', 'mod_moodlereader')];
        foreach ($menus['difficulties'] as $difficulty) {
            $levels[(string) $difficulty] = (string) $difficulty;
        }

        // Only the languages the books are in, and no language menu at all when there is just one.
        $languages = ['' => get_string('anylanguage', 'mod_moodlereader')]
            + array_map('s', booklanguage::present_options($menus['languages']));

        $row = function (string $labelkey, string $control, string $for): string {
            $label = html_writer::tag('label', get_string($labelkey, 'mod_moodlereader'), [
                'class' => 'col-sm-3 col-form-label', 'for' => $for,
            ]);
            return html_writer::div($label . html_writer::div($control, 'col-sm-9'), 'row mb-2 mx-0');
        };
        $select = fn(array $options, string $name, string $selected) => html_writer::select(
            $options,
            $name,
            $selected,
            false,
            ['class' => 'form-control', 'id' => 'mr-' . $name]
        );

        // The action's own parameters (the activity, and the student when a teacher is looking) travel as fields.
        $inner = '';
        foreach ($action->params() as $name => $value) {
            $inner .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        // Marks the request as a submitted search so results show only on demand.
        $inner .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'searchsubmit', 'value' => 1]);
        $inner .= $row('booktitle', html_writer::empty_tag('input', [
            'type' => 'text', 'name' => 'searchname', 'value' => $filters['name'] ?? '', 'id' => 'mr-searchname',
            'class' => 'form-control', 'placeholder' => get_string('booktitleplaceholder', 'mod_moodlereader'),
        ]), 'mr-searchname');
        if (booklanguage::filter_needed($menus['languages'])) {
            $inner .= $row(
                'booklanguage',
                $select($languages, 'searchlanguage', (string) ($filters['language'] ?? '')),
                'mr-searchlanguage'
            );
        }
        $inner .= $row(
            'publisher',
            $select($publishers, 'searchpublisher', (string) ($filters['publisher'] ?? '')),
            'mr-searchpublisher'
        );
        $inner .= $row('series', html_writer::empty_tag('input', [
            'type' => 'text', 'name' => 'searchseries', 'value' => $filters['series'] ?? '', 'class' => 'form-control',
            'id' => 'mr-searchseries',
        ]), 'mr-searchseries');
        $inner .= $row('genre', $select($genres, 'searchgenre', (string) ($filters['genre'] ?? '')), 'mr-searchgenre');
        $inner .= $row(
            'readinglevel',
            $select($levels, 'searchdifficulty', (string) ($filters['difficulty'] ?? '-1')),
            'mr-searchdifficulty'
        );
        $inner .= html_writer::div(
            html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-primary']) . ' ' .
            html_writer::link($action, get_string('reset'), ['class' => 'btn btn-link']),
            'mb-3'
        );

        $form = html_writer::tag('form', $inner, [
            'method' => 'get',
            'action' => $action->out_omit_querystring(),
            'class'  => 'mod-moodlereader-searchform',
        ]);

        return $this->output->heading(get_string('searchforbook', 'mod_moodlereader'), 4) . $form;
    }

    /**
     * The table for a search's results. Its column headings repeat the search in another order.
     *
     * @param reader $reader
     * @param moodle_url $action Where the search form goes.
     * @param array $filters The search, as {@see reader::request_search_filters()} gives it.
     * @return rows_table
     */
    protected function search_table(reader $reader, moodle_url $action, array $filters): rows_table {
        $url = new moodle_url($action, ['searchsubmit' => 1]);
        foreach (['name', 'publisher', 'series', 'genre', 'difficulty', 'language'] as $field) {
            $url->param('search' . $field, (string) ($filters[$field] ?? ''));
        }
        $table = new rows_table('booklist', (int) $reader->get_cm()->id, $url, [
            'cover' => '',
            'name' => get_string('book', 'mod_moodlereader'),
            'publisher' => get_string('publisher', 'mod_moodlereader'),
            'series' => get_string('series', 'mod_moodlereader'),
            'difficulty' => get_string('readinglevel', 'mod_moodlereader'),
            'genre' => get_string('genre', 'mod_moodlereader'),
            'words' => get_string('words', 'mod_moodlereader'),
            'quiz' => '',
        ], ['cover', 'quiz'], 'publisher');
        foreach (['cover', 'difficulty', 'quiz'] as $column) {
            $table->column_class($column, 'text-center');
        }
        $table->column_class('words', 'text-end');
        return $table;
    }

    /**
     * The list of books matching a search, each with a "take the quiz" button.
     *
     * @param reader $reader
     * @param stdClass[] $books
     * @param int $total Total matches (may exceed the number shown).
     * @param int $limit The cap applied to the displayed list.
     * @param \mod_moodlereader\local\eligibility|null $eligibility For a teacher's view of a student's page:
     *     each book gets a badge saying whether that student can take its quiz, and why not,
     *     instead of a button.
     * @param rows_table|null $table The table to fill, its order already applied to the books.
     * @return string HTML.
     */
    public function search_results(
        reader $reader,
        array $books,
        int $total,
        int $limit,
        ?\mod_moodlereader\local\eligibility $eligibility = null,
        ?rows_table $table = null
    ): string {
        if (!$books) {
            return $this->output->notification(get_string('nosearchresults', 'mod_moodlereader'), 'info');
        }

        $out = '';
        if ($total > $limit) {
            $out .= $this->output->notification(
                get_string('searchtoomany', 'mod_moodlereader', ['limit' => $limit, 'total' => $total]),
                'info'
            );
        } else {
            $count = get_string($eligibility ? 'awardsearchcount' : 'searchcount', 'mod_moodlereader', $total);
            $out .= html_writer::tag('p', s($count), ['class' => 'text-muted']);
        }

        $table ??= $this->search_table($reader, $reader->view_url(), ['difficulty' => -1]);
        $rows = [];

        // Wait times between quizzes: when the student may start the next one, per level (computed once each).
        // A quiz already started can always be resumed.
        global $USER, $DB;
        $waits = [];
        $started = null;
        $waitfor = function (stdClass $book) use ($reader, &$waits, &$started, $USER, $DB): int {
            if (\mod_moodlereader\local\waits::exempt($reader)) {
                return 0;
            }
            $started ??= array_flip($DB->get_fieldset_select(
                'moodlereader_attempts',
                'bookid',
                "readerid = :readerid AND userid = :userid AND state = 'inprogress' AND deleted = 0",
                ['readerid' => $reader->get_instance()->id, 'userid' => $USER->id]
            ));
            if (isset($started[(int) $book->id])) {
                return 0;
            }
            $level = (int) $book->difficulty;
            return $waits[$level] ??= \mod_moodlereader\local\waits::until($reader, (int) $USER->id, $level);
        };
        foreach ($books as $book) {
            $until = ($eligibility || empty($book->hasquiz)) ? 0 : $waitfor($book);
            $rows[] = ['cells' => [
                'cover' => $this->book_cover($reader, $book, 40, 60),
                'name' => format_string($book->name),
                'publisher' => s($book->publisher),
                'series' => s($book->series),
                'difficulty' => s((int) $book->difficulty),
                'genre' => s($this->genre_labels($book->genre)),
                'words' => s(number_format((int) $book->words)),
                'quiz' => $eligibility ? $this->eligibility_badge($eligibility, $book) : (empty($book->hasquiz)
                    ? html_writer::div(s(get_string('noquizseeteacher', 'mod_moodlereader')), 'small text-muted')
                    : ($until > 0
                        ? html_writer::div(s(\mod_moodlereader\local\waits::message($until)), 'small text-muted mr-wait')
                        : $this->take_quiz_button($reader, (int) $book->id))),
            ]];
        }

        return $out . $table->rows_html($rows, true);
    }

    /**
     * A badge, not a button: whether the student can take this book's quiz, and if not, why.
     *
     * @param \mod_moodlereader\local\eligibility $eligibility
     * @param stdClass $book
     * @return string HTML.
     */
    protected function eligibility_badge(\mod_moodlereader\local\eligibility $eligibility, stdClass $book): string {
        $reason = $eligibility->reason($book);
        if ($reason === null) {
            $text = get_string($eligibility->in_progress((int) $book->id) ? 'canresume' : 'cantake', 'mod_moodlereader');
            return html_writer::span(s($text), 'badge bg-success');
        }
        return html_writer::span(s(get_string('cannottake', 'mod_moodlereader')), 'badge bg-secondary text-dark') .
            html_writer::div(s($reason), 'small mt-1');
    }

    /**
     * The "take the quiz" button/form for a single book.
     *
     * @param reader $reader
     * @param int $bookid
     * @return string HTML.
     */
    protected function take_quiz_button(reader $reader, int $bookid): string {
        if (!\mod_moodlereader\local\connection::allows_launch()) {
            return html_writer::span(get_string('quizunavailable', 'mod_moodlereader'), 'text-muted small');
        }
        $form = html_writer::start_tag('form', [
            'method' => 'post',
            'action' => new moodle_url('/mod/moodlereader/startquiz.php'),
        ]);
        $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $reader->get_cm()->id]);
        $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'book', 'value' => $bookid]);
        $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $form .= html_writer::tag(
            'button',
            get_string('takequiz', 'mod_moodlereader'),
            ['type' => 'submit', 'class' => 'btn btn-primary btn-sm']
        );
        $form .= html_writer::end_tag('form');
        return $form;
    }

    /**
     * Expand a comma-separated list of genre codes into a readable label list.
     *
     * @param string $codes
     * @return string
     */
    protected function genre_labels(string $codes): string {
        $labels = [];
        foreach (array_filter(array_map('trim', explode(',', $codes))) as $code) {
            $labels[] = self::GENRES[$code] ?? $code;
        }
        return implode(', ', array_unique($labels));
    }
}
