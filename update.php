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
 * Processes the PayU Money payment notification and enrols the user.
 *
 * @package    enrol_payumoney
 * @copyright  2017 Exam Tutor, Venkatesan R Iyengar
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


require("../../config.php");
require_once("lib.php");
require_once($CFG->libdir . '/enrollib.php');

global $DB, $CFG, $PAGE, $OUTPUT;

/**
 * Show a clean error page for a bad/failed callback.
 *
 * @param string $message
 */
function enrol_payumoney_error_page(string $message): void {
    global $PAGE, $OUTPUT;

    $PAGE->set_context(context_system::instance());
    $PAGE->set_url('/enrol/payumoney/update.php');
    $PAGE->set_title(get_string('error'));
    $PAGE->set_heading(get_string('error'));

    echo $OUTPUT->header();
    echo $OUTPUT->notification($message, \core\output\notification::NOTIFY_ERROR);
    echo $OUTPUT->footer();
    exit;
}

/**
 * Ask PayU for the authoritative status of a transaction.
 *
 * Used when the callback hash cannot be reproduced locally, for example when
 * the payment form was generated before a salt change.
 *
 * @param string $key merchant key
 * @param string $salt merchant salt
 * @param string $txnid transaction id
 * @return array|null transaction details, or null when not verifiable
 */
function enrol_payumoney_verify_payment(string $key, string $salt, string $txnid): ?array {
    $command = 'verify_payment';
    $hash = strtolower(hash('sha512', $key . '|' . $command . '|' . $txnid . '|' . $salt));
    $production = (int)get_config('enrol_payumoney', 'checkproductionmode') === 1;
    $url = $production
        ? 'https://info.payu.in/merchant/postservice.php?form=2'
        : 'https://test.payu.in/merchant/postservice.php?form=2';

    $postfields = http_build_query([
        'key' => $key,
        'command' => $command,
        'var1' => $txnid,
        'hash' => $hash,
    ], '', '&');

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postfields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        debugging('PayU verify_payment failed: ' . $error, DEBUG_DEVELOPER);
        return null;
    }

    $json = json_decode($body, true);
    if (!is_array($json) || (int)($json['status'] ?? 0) !== 1) {
        debugging('PayU verify_payment rejected: ' . substr((string)$body, 0, 300), DEBUG_DEVELOPER);
        return null;
    }

    $details = $json['transaction_details'][$txnid] ?? null;
    return is_array($details) ? $details : null;
}

$id = required_param('id', PARAM_INT);

$response = $DB->get_record('enrol_payumoney', ['id' => $id]);
if (!$response || empty($response->auth_json)) {
    enrol_payumoney_error_page('Invalid payment reference.');
}

$data = json_decode($response->auth_json, true);
if (!is_array($data)) {
    enrol_payumoney_error_page('Invalid payment data.');
}

$statusraw = (string)($data['status'] ?? '');
$status = strtolower($statusraw);
$udf1 = (string)($data['udf1'] ?? '');

if (!empty($data['error']) && $status === '') {
    debugging('PayU gateway error: ' . $data['error'], DEBUG_DEVELOPER);
    enrol_payumoney_error_page('Payment could not be processed by PayU. Please try again or contact support.');
}

if ($status === '' || $udf1 === '') {
    enrol_payumoney_error_page('Incomplete payment notification.');
}

$parts = explode('-', $udf1);
if (count($parts) < 4) {
    enrol_payumoney_error_page('Invalid payment notification.');
}
[$courseid, $userid, $instanceid, $contextid] = array_map('intval', $parts);

$course = $DB->get_record('course', ['id' => $courseid]);
if (!$course) {
    enrol_payumoney_error_page('Invalid course in payment notification.');
}

$alreadyapproved = ((string)$response->payment_status === 'Approved');

$transaction = new stdClass();
$transaction->id = $id;
$transaction->item_name = (string)($data['productinfo'] ?? '');
$transaction->courseid = $courseid;
$transaction->userid = $userid;
$transaction->instanceid = $instanceid;
$transaction->amount = (string)($data['amount'] ?? '');
$transaction->trans_id = (string)($data['txnid'] ?? '');
$transaction->payment_id = (string)($data['payuMoneyId'] ?? '');
$transaction->timeupdated = time();

if ($status !== 'success') {
    // Failure / cancel / pending: record it, do not enrol, do not downgrade an approved txn.
    if ($alreadyapproved) {
        redirect(new moodle_url('/enrol/payumoney/return.php', ['id' => $courseid]));
    }

    if ($status === 'pending') {
        $transaction->payment_status = 'Held for Review';
    } else if ($status === 'failure') {
        $transaction->payment_status = 'Declined due to some Error';
    } else {
        $transaction->payment_status = 'Unknown';
    }

    $DB->update_record('enrol_payumoney', $transaction);
    redirect(new moodle_url('/enrol/payumoney/return.php', ['id' => $courseid]));
}

// Success: everything below must be present and signed by the gateway.
$successfields = ['txnid', 'amount', 'key', 'email', 'firstname', 'productinfo', 'udf2', 'hash'];
foreach ($successfields as $field) {
    if (!isset($data[$field]) || $data[$field] === '') {
        enrol_payumoney_error_page('Incomplete payment notification.');
    }
}

$merchantSALT = (string)get_config('enrol_payumoney', 'merchantsalt');
$merchantkey = (string)get_config('enrol_payumoney', 'merchantkey');
if ($merchantSALT === '' || $merchantkey === '') {
    enrol_payumoney_error_page('Payment gateway is not configured.');
}
if ((string)$data['key'] !== $merchantkey) {
    enrol_payumoney_error_page('Payment gateway key mismatch.');
}

$udf2 = (string)$data['udf2'];

// PayU reverse hash: salt|status|udf10..udf3|udf2|udf1|email|firstname|productinfo|amount|txnid|key.
// When PayU adds convenience charges, the fee is prepended to the signed string.
$additional = trim((string)($data['additionalCharges'] ?? $data['additional_charges'] ?? ''));
$str = ($additional !== '' ? $additional . '|' : '') .
    $merchantSALT . '|' . $statusraw . '|||||||||' . $udf2 . '|' . $udf1 . '|' .
    $data['email'] . '|' . $data['firstname'] . '|' . $data['productinfo'] . '|' .
    $data['amount'] . '|' . $data['txnid'] . '|' . $data['key'];
$generatedhash = strtolower(hash('sha512', $str));

$verified = null;
if (!hash_equals($generatedhash, strtolower((string)$data['hash']))) {
    // A stale form (old salt) or a gateway-side fee can break the local hash.
    // Reconcile with PayU before rejecting money that was actually captured.
    $verified = enrol_payumoney_verify_payment($merchantkey, $merchantSALT, (string)$data['txnid']);
    if (!$verified
            || strtolower((string)($verified['status'] ?? '')) !== 'success'
            || strtolower((string)($verified['unmappedstatus'] ?? '')) !== 'captured'
            || (string)($verified['txnid'] ?? '') !== (string)$data['txnid']
            || (string)($verified['udf1'] ?? '') !== $udf1) {
        enrol_payumoney_error_page('We received your payment but could not confirm it automatically. ' .
            'Please contact support with transaction ID ' . s((string)$data['txnid']) . '.');
    }
}

$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
$context = context_course::instance($courseid, IGNORE_MISSING);
$plugininstance = $DB->get_record('enrol', ['id' => $instanceid, 'enrol' => 'payumoney', 'status' => 0]);

if (!$user || !$context || !$plugininstance || (int)$plugininstance->courseid !== $courseid) {
    enrol_payumoney_error_page('Invalid user, course or enrolment instance.');
}

$plugin = enrol_get_plugin('payumoney');
$expectedcost = (float)($plugininstance->cost > 0 ? $plugininstance->cost : $plugin->get_config('cost'));
if ($verified !== null) {
    // transaction_amount is the course price; amt includes PayU's convenience fee.
    $paidamount = isset($verified['transaction_amount'])
        ? (float)$verified['transaction_amount']
        : (float)($verified['amt'] ?? 0) - (float)($verified['additional_charges'] ?? 0);
} else {
    $paidamount = (float)$data['amount'];
}
if (abs($paidamount - $expectedcost) > 0.01) {
    enrol_payumoney_error_page('The paid amount does not match the course price.');
}

$alreadyenrolled = $DB->record_exists('user_enrolments', [
    'enrolid' => $plugininstance->id,
    'userid' => $user->id,
]);

$transaction->payment_status = 'Approved';

if (!$alreadyenrolled && !$alreadyapproved) {
    $timestart = $plugininstance->enrolstartdate ?: time();
    $timeend = 0;
    if ($plugininstance->enrolperiod > 0) {
        $timeend = $timestart + $plugininstance->enrolperiod;
    } else if ($plugininstance->enrolenddate > 0) {
        $timeend = $plugininstance->enrolenddate;
    }
    $roleid = $plugininstance->roleid ?: $DB->get_field('role', 'id', ['shortname' => 'student']);

    try {
        $plugin->enrol_user($plugininstance, $user->id, $roleid, $timestart, $timeend);
    } catch (Throwable $e) {
        // A concurrent callback may have enrolled the user already.
        if (!$DB->record_exists('user_enrolments', [
            'enrolid' => $plugininstance->id,
            'userid' => $user->id,
        ])) {
            debugging('PayU enrolment failed for txn ' . $data['txnid'] . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER);
            enrol_payumoney_error_page('Payment succeeded but enrolment failed. Please contact support.');
        }
    }
}

$DB->update_record('enrol_payumoney', $transaction);
redirect(new moodle_url('/enrol/payumoney/return.php', ['id' => $courseid]));
