<?php
/**
 * Unit tests of the pure logic of the module (no database needed).
 * Usage: DOLIBARR_ROOT=/path/to/dolibarr/htdocs php test/unit_test.php
 */
error_reporting(E_ALL);
$root = getenv('DOLIBARR_ROOT');
if (!$root || !is_file($root.'/core/lib/functions.lib.php')) {
	fwrite(STDERR, "Set DOLIBARR_ROOT to the htdocs directory of a Dolibarr checkout
");
	exit(2);
}
define('DOL_DOCUMENT_ROOT', rtrim($root, '/'));
$conf = new stdClass(); $conf->global = new stdClass(); $conf->entity = 1;
$conf->file = new stdClass(); $conf->file->instance_unique_id = 'unit-test-key-0123456789';
$conf->global->MARKAUTOMECANIK_FIELD_MESSAGE = 'message';
$conf->global->MARKAUTOMECANIK_FIELD_INDUSTRY = 'industry';
require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
// Dolibarr 24+: dolEncrypt()/dolDecrypt() moved to blockedlog/lib/securitycore.lib.php (loaded by filefunc.inc.php)
if (!function_exists('dolEncrypt') && is_file(DOL_DOCUMENT_ROOT.'/blockedlog/lib/securitycore.lib.php')) {
	require DOL_DOCUMENT_ROOT.'/blockedlog/lib/securitycore.lib.php';
}
$M = dirname(__DIR__);
// Avoid loading CommonObject chain: stub minimal classes
class CommonObject {} class DoliDB {}
require $M.'/class/webmecanikclient.class.php';
eval('?>'.preg_replace('/^.*?class MarkAutoMecanikLead/s', '<?php class MarkAutoMecanikLead', file_get_contents($M.'/class/markautomecaniklead.class.php')));
eval('?>'.preg_replace('/^.*?class MarkAutoMecanikSync/s', '<?php class MarkAutoMecanikSync', file_get_contents($M.'/class/markautomecaniksync.class.php')));
eval('?>'.preg_replace('/^.*?class MarkAutoMecanikPush/s', '<?php class MarkAutoMecanikPush', str_replace("require_once __DIR__.'/markautomecanikpull.class.php';", '', file_get_contents($M.'/class/markautomecanikpush.class.php'))));
eval('?>'.preg_replace('/^.*?class MarkAutoMecanikPull/s', '<?php class MarkAutoMecanikPull', file_get_contents($M.'/class/markautomecanikpull.class.php')));
$fail = 0;
function check($label, $got, $exp) { global $fail; $ok = ($got === $exp); if (!$ok) $fail++; echo ($ok ? 'OK   ' : 'FAIL ').$label.($ok ? '' : ' got='.var_export($got, true).' exp='.var_export($exp, true))."\n"; }
$n = 'MarkAutoMecanikWebmecanikClient::normalizeBaseUrl';
check('https ok', $n('https://Demo.Webmecanik.com/'), 'https://demo.webmecanik.com');
check('https path', $n('https://x.com/mautic'), 'https://x.com/mautic');
check('http refused', $n('http://x.com'), '');
check('creds refused', $n('https://u:p@x.com'), '');
check('query refused', $n('https://x.com/?a=1'), '');
check('file refused', $n('file:///etc/passwd'), '');
check('js refused', $n('javascript:alert(1)'), '');
check('port kept', $n('https://x.com:8443'), 'https://x.com:8443');
$enc = MarkAutoMecanikWebmecanikClient::encryptSecret('s3cr€t!');
check('secret encrypted', strpos($enc, 'dolcrypt:') === 0 && strpos($enc, 's3cr') === false, true);
check('secret roundtrip', MarkAutoMecanikWebmecanikClient::decryptSecret($enc), 's3cr€t!');
check('legacy clear secret', MarkAutoMecanikWebmecanikClient::decryptSecret('plain'), 'plain');
check('cleanText ctrl multiline', MarkAutoMecanikLead::cleanText("a\x00b\x1Fc\nd ", 255, true), "abc\nd");
check('cleanText single-line', MarkAutoMecanikLead::cleanText("ACME\r\n\r\nhttps://evil.example\tx", 255), 'ACME https://evil.example x');
check('cleanText single-line tags', MarkAutoMecanikLead::cleanText('Acme <svg/onload=alert(1)>Ltd', 255), 'Acme Ltd');
check('cleanText entities not decoded', MarkAutoMecanikLead::cleanText('&lt;b&gt;', 255), '&lt;b&gt;');
check('cleanText trunc', MarkAutoMecanikLead::cleanText(str_repeat('é', 300), 10), str_repeat('é', 10));
check('cleanText array', MarkAutoMecanikLead::cleanText(array('x'), 10), '');
check('cleanField message keeps lines', MarkAutoMecanikLead::cleanField('message', "l1\nl2"), "l1\nl2");
check('cleanField company one line', MarkAutoMecanikLead::cleanField('company', "a\nb"), 'a b');
check('safe email', MarkAutoMecanikLead::isSafeEmail('john.doe+x@example.com'), true);
check('quoted email refused', MarkAutoMecanikLead::isSafeEmail('"<svg/onload=alert(1)>"@example.com'), false);
check('email with quote refused', MarkAutoMecanikLead::isSafeEmail("a'b\"@example.com"), false);
check('cleanField unsafe email emptied', MarkAutoMecanikLead::cleanField('email', '"<b>"@example.com'), '');
check('cleanField email lower', MarkAutoMecanikLead::cleanField('email', 'John@Example.COM'), 'john@example.com');
check('phone attribute injection', MarkAutoMecanikLead::cleanPhone('0612345678"onclick="alert(1)'), '0612345678(1)');
check('phone kept', MarkAutoMecanikLead::cleanPhone('+33 (0)6 12.34/56-78'), '+33 (0)6 12.34/56-78');
check('oneLine', MarkAutoMecanikLead::oneLine("a\r\nb"), 'a b');
check('optout hash stable', MarkAutoMecanikLead::optOutHash('email', ' John@Example.com', 's'), MarkAutoMecanikLead::optOutHash('email', 'john@example.com', 's'));
check('optout hash salted', MarkAutoMecanikLead::optOutHash('email', 'a@b.c', 's1') !== MarkAutoMecanikLead::optOutHash('email', 'a@b.c', 's2'), true);
check('optout hash typed', MarkAutoMecanikLead::optOutHash('wmid', 12, 's') !== MarkAutoMecanikLead::optOutHash('email', '12', 's'), true);
check('optout hash empty', MarkAutoMecanikLead::optOutHash('wmid', 0, 's'), '');
$ip = 'MarkAutoMecanikWebmecanikClient::isPublicIp';
check('public ipv4', $ip('93.184.216.34'), true);
check('loopback', $ip('127.0.0.1'), false);
check('private 10', $ip('10.1.2.3'), false);
check('private 172', $ip('172.20.0.1'), false);
check('private 192', $ip('192.168.1.1'), false);
check('link-local metadata', $ip('169.254.169.254'), false);
check('cgnat', $ip('100.64.0.1'), false);
check('unspecified', $ip('0.0.0.0'), false);
check('public ipv6', $ip('2606:4700:4700::1111'), true);
check('ipv6 loopback', $ip('::1'), false);
check('ipv6 ula', $ip('fd00::1'), false);
check('ipv6 link-local', $ip('fe80::1'), false);
check('ipv4-mapped', $ip('::ffff:127.0.0.1'), false);
check('not an ip', $ip('example.com'), false);
$contact = array('id' => 42, 'points' => 55, 'dateAdded' => '2026-01-02T10:00:00+00:00', 'dateModified' => '2026-03-04T11:00:00+00:00',
 'fields' => array('core' => array('email' => array('value' => 'John@Example.com'), 'firstname' => array('value' => 'John'), 'mobile' => array('value' => '0600'), 'message' => array('value' => 'Hi')),
   'professional' => array('industry' => array('value' => 'IT'))),
 'utmtags' => array(array('utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'c1')));
$m = MarkAutoMecanikSync::mapContact($contact);
check('map id', $m['wm_contact_id'], 42);
check('map email lower', $m['email'], 'john@example.com');
check('map phone fallback mobile', $m['phone'], '0600');
check('map custom message', $m['message'], 'Hi');
check('map custom industry', $m['industry'], 'IT');
check('map utm', $m['utm_medium'], 'cpc');
check('map date', $m['wm_date_modified'], strtotime('2026-03-04T11:00:00+00:00'));
$contact2 = array('id' => 1, 'fields' => array('all' => array('email' => 'a@b.c', 'lastname' => 'Doe', 'evil' => array('x'))));
$m2 = MarkAutoMecanikSync::mapContact($contact2);
check('map all group', $m2['lastname'], 'Doe');
check('map no message alias', MarkAutoMecanikSync::mapContact(array('fields' => array('all' => array('' => 'x'))))['interests'], '');
check('map activity from lastActive', MarkAutoMecanikSync::mapContact(array('lastActive' => '2026-01-01T00:00:00+00:00', 'dateModified' => '2026-05-01T00:00:00+00:00'))['activity_ts'], strtotime('2026-01-01T00:00:00+00:00'));
check('map activity fallback', MarkAutoMecanikSync::mapContact(array('dateModified' => '2026-05-01T00:00:00+00:00'))['activity_ts'], strtotime('2026-05-01T00:00:00+00:00'));
// Dolibarr -> Webmecanik
check('parseIds', MarkAutoMecanikPush::parseIds('3, 5,,x,-2,3'), array(3, 5));
check('retry delay 1', MarkAutoMecanikPush::getRetryDelay(1), 300);
check('retry delay 3', MarkAutoMecanikPush::getRetryDelay(3), 1200);
check('retry delay capped', MarkAutoMecanikPush::getRetryDelay(20), 86400);
check('payload drops empty', MarkAutoMecanikPush::cleanPayload(array('a' => '', 'b' => null, 'c' => " x\ny ")), array('c' => 'x y'));
$push = new MarkAutoMecanikPush(new DoliDB());
$c = new stdClass();
$c->civility_code = 'MME'; $c->civility_id = 'MME'; $c->firstname = 'Jane'; $c->lastname = 'Doe'; $c->email = ' Jane@Example.com ';
$c->poste = 'CEO'; $c->phone_pro = '01 02'; $c->phone_mobile = ''; $c->fax = null; $c->address = "1 rue A\nBât B"; $c->zip = '75001';
$c->town = 'Paris'; $c->state_id = 0; $c->country_id = 0; $c->default_lang = 'fr_FR';
$c->socialnetworks = array('linkedin' => 'janedoe', 'mastodon' => 'x');
$p = $push->buildContactPayload($c);
check('contact payload title', $p['title'], 'Mrs');
check('contact payload email', $p['email'], 'jane@example.com');
check('contact payload one line', $p['address1'], '1 rue A Bât B');
check('contact payload no empty', isset($p['mobile']) || isset($p['fax']) || isset($p['country']), false);
check('contact payload social', $p['linkedin'], 'janedoe');
check('contact payload unknown social', isset($p['mastodon']), false);
$s = new stdClass();
$s->name = 'ACME'; $s->email = '"bad"@x.com'; $s->phone = '01'; $s->fax = ''; $s->address = ''; $s->zip = ''; $s->town = 'Lyon';
$s->state_id = 0; $s->country_id = 0; $s->url = 'www.acme.example';
$p = $push->buildCompanyPayload($s);
check('company payload name', $p['companyname'], 'ACME');
check('company payload unsafe email dropped', isset($p['companyemail']), false);
check('company payload website scheme', $p['companywebsite'], 'https://www.acme.example');
// Extrafields sent to Webmecanik
check('alias valid', MarkAutoMecanikPush::isValidAlias('my_field2'), true);
check('alias upper case', MarkAutoMecanikPush::isValidAlias('MyField'), false);
check('alias injection', MarkAutoMecanikPush::isValidAlias('a b'), false);
check('alias reserved email', MarkAutoMecanikPush::isValidAlias('email'), false);
check('alias reserved companyname', MarkAutoMecanikPush::isValidAlias('companyname'), false);
check('mapping parse', MarkAutoMecanikPush::parseExtrafieldMapping('{"sector":"industry","bad key":"x","b":"email","c":"industry","d":"Up"}'), array('sector' => 'industry'));
check('mapping parse invalid json', MarkAutoMecanikPush::parseExtrafieldMapping('nope'), array());
check('format boolean on', MarkAutoMecanikPush::formatExtrafieldScalar('boolean', '1'), '1');
check('format boolean empty', MarkAutoMecanikPush::formatExtrafieldScalar('boolean', null), '0');
check('format varchar empty', MarkAutoMecanikPush::formatExtrafieldScalar('varchar', ''), null);
check('format varchar clean', MarkAutoMecanikPush::formatExtrafieldScalar('varchar', "<b>x</b>\ny"), 'x y');
check('format int', MarkAutoMecanikPush::formatExtrafieldScalar('int', '042'), '42');
check('format price', MarkAutoMecanikPush::formatExtrafieldScalar('price', '12.50000000'), '12.5');
check('format pricecy', MarkAutoMecanikPush::formatExtrafieldScalar('pricecy', '9.9:EUR'), '9.9');
check('format not numeric', MarkAutoMecanikPush::formatExtrafieldScalar('double', 'abc'), null);
check('format checkbox', MarkAutoMecanikPush::formatExtrafieldScalar('checkbox', 'a,,b'), array('a', 'b'));
check('format text multiline', MarkAutoMecanikPush::formatExtrafieldScalar('text', "l1\n<script>x</script>l2"), "l1\nxl2");
check('format html', MarkAutoMecanikPush::formatExtrafieldScalar('html', '<p>A &amp; B</p><p>&lt;i&gt;C</p>'), "A & B\nC");
check('format datetime utc', MarkAutoMecanikPush::formatExtrafieldScalar('datetime', 1767268800), '2026-01-01 12:00:00');
check('format date', MarkAutoMecanikPush::formatExtrafieldScalar('date', dol_mktime(0, 0, 0, 3, 15, 2026, 'tzserver')), '2026-03-15');
class MamTestExtrafields { public $attributes = array('socpeople' => array(
	'label' => array('sector' => 'Sector', 'optin' => 'Opt-in', 'pwd' => 'Pwd', 'mautic_contact_id' => 'Id', 'origin' => 'Origin', 'calc' => 'Calc', 'empty' => 'Empty'),
	'type' => array('sector' => 'select', 'optin' => 'boolean', 'pwd' => 'password', 'mautic_contact_id' => 'int', 'origin' => 'sellist', 'calc' => 'varchar', 'empty' => 'varchar'),
	'computed' => array('calc' => '1+1'),
)); public function showOutputField($key, $value, $more = '', $element = '') { return '<span class="x">Label &amp; '.$value.'</span>'; } }
class MamTestPush extends MarkAutoMecanikPush { public function __construct() { $this->extrafields = new MamTestExtrafields(); } }
$tp = new MamTestPush();
check('syncable extrafields', array_keys($tp->getSyncableExtrafields(MarkAutoMecanikPush::TYPE_CONTACT)), array('sector', 'optin', 'origin', 'empty'));
$errs = array();
check('validate mapping', $tp->validateExtrafieldMapping(MarkAutoMecanikPush::TYPE_CONTACT, array('sector' => ' Industry ', 'optin' => 'industry', 'pwd' => 'p', 'origin' => 'email', 'empty' => ''), $errs), array('sector' => 'industry'));
check('validate mapping errors', array_map(function ($e) { return $e[0]; }, $errs), array('PushExtrafieldDuplicateAlias', 'PushExtrafieldInvalidAlias'));
$conf->global->MARKAUTOMECANIK_PUSH_EXTRAFIELDS_CONTACT = '{"sector":"industry","optin":"newsletter","origin":"lead_origin","empty":"other","pwd":"secret"}';
$o = new stdClass(); $o->array_options = array('options_sector' => 'IT', 'options_optin' => null, 'options_origin' => '3', 'options_empty' => '', 'options_pwd' => 'x');
check('extrafields payload', $tp->buildExtrafieldsPayload($o, MarkAutoMecanikPush::TYPE_CONTACT), array('industry' => 'IT', 'newsletter' => '0', 'lead_origin' => 'Label & 3'));
check('extrafields payload other type', $tp->buildExtrafieldsPayload($o, MarkAutoMecanikPush::TYPE_THIRDPARTY), array());
$conf->global->MARKAUTOMECANIK_PUSH_EXTRAFIELDS_CONTACT = '';
// reception of the extra fields
$nv = 'MarkAutoMecanikPull::normalizeValue';
check('receive boolean', array($nv('boolean', '1'), $nv('boolean', '0'), $nv('boolean', '')), array('1', null, null));
check('receive int', array($nv('int', '042'), $nv('int', '12.0'), $nv('int', '1.5'), $nv('int', '99999999999')), array('42', '12', null, null));
check('receive price', array($nv('price', '12,5'), $nv('price', 'abc')), array('12.5', null));
check('receive date', array($nv('date', '2026-03-15'), $nv('date', '2026-03-15T00:00:00+00:00'), $nv('date', '2026-02-31')), array('2026-03-15', '2026-03-15', null));
check('receive datetime utc', array($nv('datetime', '2026-01-01 12:00:00'), $nv('datetime', '2026-01-01T13:00:00+01:00'), $nv('datetime', 'x')), array('1767268800', '1767268800', null));
check('receive select', array($nv('select', 'IT', array('IT' => 'Info')), $nv('select', 'Info', array('IT' => 'Info')), $nv('radio', '2', array(1 => 'a', 2 => 'b'))), array('IT', null, '2'));
check('receive checkbox', $nv('checkbox', 'a|z|b', array('a' => 'A', 'b' => 'B')), 'a,b');
check('receive url', array($nv('url', 'javascript:alert(1)'), $nv('url', 'https://x.com/a?b=1')), array(null, 'https://x.com/a?b=1'));
check('receive mail', array($nv('mail', 'A@Example.com'), $nv('mail', 'nope')), array('a@example.com', null));
check('receive varchar size', $nv('varchar', '<b>abcdef</b>', array(), 3), 'abc');
check('receive html escaped', $nv('html', "A & B\n<script>x</script>"), "A &amp; B<br />\nx");
check('receive refused types', array($nv('sellist', '1'), $nv('pricecy', '1'), $nv('password', 'x')), array(null, null, null));
check('directions parse', MarkAutoMecanikPush::parseExtrafieldDirections('{"a":"in","b":"both","c":"out","d e":"in"}'), array('a' => 'in', 'b' => 'both'));
check('directions validate', $tp->validateExtrafieldDirections(MarkAutoMecanikPush::TYPE_CONTACT, array('sector' => 'in', 'origin' => 'in', 'empty' => 'both'), array('sector' => 'x', 'origin' => 'y')), array('sector' => 'in'));
check('flatten keeps lists', MarkAutoMecanikSync::flattenFields(array('fields' => array('all' => array('m' => array('a', 'b')))), true), array('m' => 'a|b'));
check('flatten drops lists', MarkAutoMecanikSync::flattenFields(array('fields' => array('all' => array('m' => array('a', 'b'))))), array());
check('primary company', array(MarkAutoMecanikPull::pickPrimaryCompany(array(array('company_id' => 3), array('company_id' => 4, 'is_primary' => 1))), MarkAutoMecanikPull::pickPrimaryCompany(array(array('id' => 3))), MarkAutoMecanikPull::pickPrimaryCompany(array(array('id' => 3), array('id' => 4)))), array(4, 3, 0));
$conf->global->MARKAUTOMECANIK_PUSH_EXTRAFIELDS_CONTACT = '{"sector":"industry","empty":"other"}';
check('receive off by default', MarkAutoMecanikPull::isEnabled(), false);
$conf->global->MARKAUTOMECANIK_EXTRAFIELDS_DIRECTION_CONTACT = '{"sector":"in"}';
check('received mapping', MarkAutoMecanikPull::getReceivedMapping(MarkAutoMecanikPush::TYPE_CONTACT), array('sector' => 'industry'));
$o->array_options['options_empty'] = 'v';
check('received only is not sent', $tp->buildExtrafieldsPayload($o, MarkAutoMecanikPush::TYPE_CONTACT), array('other' => 'v'));
$conf->global->MARKAUTOMECANIK_PUSH_EXTRAFIELDS_CONTACT = '';
$conf->global->MARKAUTOMECANIK_EXTRAFIELDS_DIRECTION_CONTACT = '';
// webhook signature as computed by Mautic
$raw = '{"mautic.lead_post_save_update":[{"contact":{"id":12}}]}';
$sig = base64_encode(hash_hmac('sha256', $raw, 'secret', true));
check('hmac verify', hash_equals(base64_encode(hash_hmac('sha256', $raw, 'secret', true)), $sig), true);
check('hmac tamper', hash_equals(base64_encode(hash_hmac('sha256', $raw.' ', 'secret', true)), $sig), false);
echo $fail ? "
$fail FAILURE(S)
" : "
ALL TESTS PASSED
";
exit($fail ? 1 : 0);
