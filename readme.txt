Enrolment in Moodle using PayUMoney payment gateway for paid courses

This plugin helps admins and webmasters use PayUMoney as the payment gateway. PayUMoney.com is one of the most commonly used payment gateways in India offers considerable number of features unsupported by other payment gateways like Paypal. This plugin has all the settings for development as well as for production usage. Its easy to install, set up and effective.

Installation Guidence : 

Login to your moodle site as an “admin user” and follow the steps.

1) Upload the zip package from Site administration > Plugins > Install plugins. Choose Plugin type 'Enrolment method (enrol)'. Upload the ZIP package, check the acknowledgement and install.

2) Go to Enrolments > Manage enrol plugins > Enable 'PayUMoney' from list

3) Click 'Settings' which will lead to the settings page of the plugin

4) Provide merchant credentials for PayUMoney, select the checkbox as per requirement. Save the settings.

5) Select any course from course listing page.

6) Go to Course administration > Users > Enrolment methods > Add method 'PayUMoney' from the dropdown. Set 'Custom instance name', 'Enrol cost' etc and add the method. If require you may also set enrolment period.

This completes all the steps from the administrator end. Now registered users can login to the Moodle site and view the course after a successful payment.

The student/user enrols the course with enrolment_form.php and payment is made at https://secure.payu.in/_payment. After successful payment user will be redirected to the course page. Payment errors are captured in the file update.php.

NOTE: Before using this plugin you need merchant key and merchant salt from payumoney. You can get them from your payumoney dashboard->My account
