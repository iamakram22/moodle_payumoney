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

/**
 * PayU Money enrolment plugin upgrade steps.
 *
 * @package    enrol_payumoney
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the PayU Money enrolment plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_enrol_payumoney_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120300) {
        // payment_status is written with 'Declined due to some Error' (27 chars);
        // widen old 20-char installs and keep install.xml in sync.
        $table = new xmldb_table('enrol_payumoney');
        $field = new xmldb_field('payment_status', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '0', 'tax');
        if ($dbman->field_exists($table, $field)) {
            $dbman->change_field_precision($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120300, 'enrol', 'payumoney');
    }

    return true;
}
