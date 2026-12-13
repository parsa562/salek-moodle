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
 * Forgot password page.
 *
 * @package    core
 * @subpackage auth
 * @copyright  2006 Petr Skoda {@link http://skodak.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir.'/formslib.php');
require_once($CFG->dirroot.'/user/lib.php');
require_once('lib.php');

/**
 * Reset forgotten password form definition.
 *
 * @package    core
 * @subpackage auth
 * @copyright  2006 Petr Skoda {@link http://skodak.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class login_forgot_password_form extends moodleform {

    /**
     * Define the forgot password form.
     */
    function definition() {
        global $USER;

        $mform    = $this->_form;
        $mform->setDisableShortforms(true);

        // Hook for plugins to extend form definition.
        core_login_extend_forgot_password_form($mform);

        $mform->addElement('header', 'searchbyusername', get_string('searchbyusername'), '');

        $purpose = \core\user::edit_map_field_purpose($USER->id, 'username');
        $mform->addElement('text', 'username', get_string('username'), 'size="20"' . $purpose);
        $mform->setType('username', PARAM_RAW);

        $mform->addElement('header', 'searchbyemail', get_string('searchbyemail'), '');

        $purpose = \core\user::edit_map_field_purpose($USER->id, 'email');
        $mform->addElement('text', 'email', get_string('email'), 'maxlength="100" size="30"' . $purpose);
        $mform->setType('email', PARAM_RAW_TRIMMED);

        // Neither field is locked by the other (Moodle locked each while the other had a value: a
        // browser that fills both at once, as when a saved email address is chosen, locked both,
        // and the form could not be used until the page was reloaded). Both filled by hand: the
        // validation asks for one of them, and both stay editable.

        // A browser that fills both fields at once (a saved email address chosen in one of them):
        // the value stays in one field only, an email address in the email field, anything else in
        // the username field (the field chosen, when the two values differ); the other is emptied.
        // Typing or pasting is left alone (only a fill by the browser, which changes both fields at
        // the same moment, is tidied).
        global $PAGE;
        $PAGE->requires->js_amd_inline(<<<'JS'
(function() {
    var username = document.getElementById('id_username');
    var email = document.getElementById('id_email');
    if (!username || !email) {
        return;
    }
    var changed = {};
    var byBrowser = function(field) {
        try {
            return field.matches(':autofill');
        } catch (e) {
            try {
                return field.matches(':-webkit-autofill');
            } catch (e2) {
                return false;
            }
        }
    };
    var tidy = function(event) {
        var field = event.target;
        var other = field === username ? email : username;
        var now = Date.now();
        changed[field.id] = now;
        // (Keys, pasting, deleting: the user's own input.)
        if (event.inputType && event.inputType !== 'insertReplacementText') {
            return;
        }
        if (!field.value.trim() || !other.value.trim()) {
            return;
        }
        if (now - (changed[other.id] || 0) > 50 && !(byBrowser(field) && byBrowser(other))) {
            return;
        }
        var keep;
        if (field.value.trim() === other.value.trim()) {
            keep = /^[^\s@]+@[^\s@]+$/.test(email.value.trim()) ? email : username;
        } else {
            keep = document.activeElement === username ? username : email;
        }
        var empty = keep === email ? username : email;
        empty.value = '';
        empty.dispatchEvent(new Event('change', {bubbles: true}));
    };
    username.addEventListener('input', tidy);
    email.addEventListener('input', tidy);
})();
JS
        );

        $mform->addElement('html', '<hr />');

        // Adds a reCAPTCHA element to the forgot password form if the forgot password captcha is enabled.
        if (forgotpassword_captcha_enabled()) {
            $mform->addElement('recaptcha', 'recaptcha_element', '');
        }

        $submitlabel = get_string('search');
        $mform->addElement('submit', 'submit', $submitlabel);
    }

    /**
     * Validate user input from the forgot password form.
     * @param array $data array of submitted form fields.
     * @param array $files submitted with the form.
     * @return array errors occuring during validation.
     */
    function validation($data, $files) {

        $errors = parent::validation($data, $files);

        if (forgotpassword_captcha_enabled()) {
            $recaptchaelement = $this->_form->getElement('recaptcha_element');
            if (!empty($this->_form->_submitValues['g-recaptcha-response'])) {
                $response = $this->_form->_submitValues['g-recaptcha-response'];
                if (!$recaptchaelement->verify($response)) {
                    $errors['recaptcha_element'] = get_string('incorrectpleasetryagain', 'auth');
                }
            } else {
                $errors['recaptcha_element'] = get_string('missingrecaptchachallengefield');
            }
        }

        // Extend validation for any form extensions from plugins.
        $errors = array_merge($errors, core_login_validate_extend_forgot_password_form($data));

        $errors += core_login_validate_forgot_password_data($data);

        return $errors;
    }

}
