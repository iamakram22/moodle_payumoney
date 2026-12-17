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
 * Receives the PayU Money success/failure POST and stores it for verification.
 *
 * @package    enrol_payumoney
 * @copyright  2017 Exam Tutor, Venkatesan R Iyengar
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('NO_MOODLE_COOKIES', true);

require("../../config.php");

global $DB;

// PayU sends POST on success and may redirect with GET on cancel/failure.
$data = array_merge($_GET, $_POST);
if (empty($data)) {
    http_response_code(400);
    echo 'Invalid request';
    exit;
}

$json = json_encode($data);
if ($json === false) {
    http_response_code(400);
    echo 'Invalid payload';
    exit;
}

$record = new stdClass();
$record->auth_json = $json;
$record->timeupdated = time();

$id = $DB->insert_record('enrol_payumoney', $record, true);

redirect(new moodle_url('/enrol/payumoney/update.php', ['id' => $id]));
