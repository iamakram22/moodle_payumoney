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
 * PayU Money enrolment form.
 *
 * @package    enrol_payumoney
 * @copyright  2017 Exam Tutor, Venkatesan R Iyengar
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG, $USER, $DB;

$merchantkey = $this->get_config('merchantkey');
$merchantSALT = $this->get_config('merchantsalt');
$txnid = substr(hash('sha256', mt_rand() . microtime()), 0, 20);
$amount = $cost;
$productinfo = $coursefullname;

if ($this->get_config('checkproductionmode') == 1) {
    $url = 'https://secure.payu.in/_payment';
} else {
    $url = 'https://test.payu.in/_payment';
}

$udf1 = $instance->courseid . '-' . $USER->id . '-' . $instance->id . '-' . $context->id;
$enrolperiod = $instance->enrolperiod; // udf2

// Phone source is configurable on the plugin settings page.
$phonesource = (string) $this->get_config('phonesource');
if ($phonesource === '') {
    $phonesource = 'phone1';
}
$rawphone = '';
if (strpos($phonesource, 'profile_field_') === 0) {
    $shortname = substr($phonesource, strlen('profile_field_'));
    $field = $DB->get_record('user_info_field', ['shortname' => $shortname], 'id');
    if ($field) {
        $rawphone = (string) $DB->get_field('user_info_data', 'data', [
            'userid' => $USER->id,
            'fieldid' => $field->id,
        ]);
    }
} else if (in_array($phonesource, ['phone1', 'phone2'], true)) {
    $rawphone = (string) ($USER->{$phonesource} ?? '');
}

$normalise = static function(string $value): string {
    $digits = preg_replace('/[^0-9]/', '', $value);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        return substr($digits, -10);
    }
    if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        return substr($digits, -10);
    }
    return $digits;
};
$phone = $normalise($rawphone);
$phonevalid = strlen($phone) === 10;

// Hash sequence: key|txnid|amount|productinfo|firstname|email|udf1|udf2|...|salt
$hashSequence = $merchantkey . '|' . $txnid . '|' . $amount . '|' . $productinfo . '|' .
    $USER->firstname . '|' . $USER->email . '|' . $udf1 . '|' . $enrolperiod .
    '|||||||||' . $merchantSALT;
$fingerprint = strtolower(hash('sha512', $hashSequence));

$surl = $CFG->wwwroot . '/enrol/payumoney/ipn.php';
$furl = $CFG->wwwroot . '/enrol/payumoney/return.php?id=' . $course->id;
?>
<div class="card border-0 shadow-sm mx-auto" style="max-width: 560px;">
    <div class="card-body p-4">
        <div class="d-flex align-items-start justify-content-between mb-3">
            <div>
                <div class="h5 mb-1">
                    Pay <?php echo s($instance->currency . ' ' . $localisedcost); ?>
                </div>
                <div class="text-muted small">Secure payment via PayU</div>
            </div>
            <span class="badge rounded-pill bg-light text-dark border px-3 py-2">PayU</span>
        </div>

        <div class="text-muted small mb-4">Cards &middot; Net Banking &middot; UPI</div>

        <form method="post" action="<?php echo s($url); ?>" accept-charset="utf-8">
            <input type="hidden" name="key" value="<?php echo s($merchantkey); ?>" />
            <input type="hidden" name="hash" value="<?php echo s($fingerprint); ?>" />
            <input type="hidden" name="txnid" value="<?php echo s($txnid); ?>" />
            <input type="hidden" name="amount" value="<?php echo s($amount); ?>" />
            <input type="hidden" name="productinfo" value="<?php echo s($productinfo); ?>" />
            <input type="hidden" name="firstname" value="<?php echo s($USER->firstname); ?>" />
            <input type="hidden" name="email" value="<?php echo s($USER->email); ?>" />
            <input type="hidden" name="surl" value="<?php echo s($surl); ?>" />
            <input type="hidden" name="furl" value="<?php echo s($furl); ?>" />
            <input type="hidden" name="udf1" value="<?php echo s($udf1); ?>" />
            <input type="hidden" name="udf2" value="<?php echo s($enrolperiod); ?>" />

            <?php if ($phonevalid) { ?>
                <input type="hidden" name="phone" value="<?php echo s($phone); ?>" />
            <?php } else { ?>
                <div class="mb-3 text-start">
                    <label class="form-label" for="payu_phone">Mobile number</label>
                    <input type="tel"
                           class="form-control"
                           id="payu_phone"
                           name="phone"
                           value="<?php echo s($phone); ?>"
                           inputmode="numeric"
                           pattern="[0-9]{10}"
                           maxlength="10"
                           autocomplete="tel"
                           required />
                    <div class="form-text">10-digit mobile number for the payment receipt.</div>
                </div>
            <?php } ?>

            <button type="submit" class="btn btn-primary btn-lg w-100">
                Pay <?php echo s($instance->currency . ' ' . $localisedcost); ?> securely
            </button>

            <div class="text-center text-muted small mt-3">
                <i class="fa fa-lock me-1" aria-hidden="true"></i>
                You will be redirected to PayU's secure payment page.
            </div>
        </form>
    </div>
</div>
