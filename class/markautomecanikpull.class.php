<?php
/* Copyright (C) 2026 Michel L'Hostis
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       markautomecanik/class/markautomecanikpull.class.php
 * \ingroup    markautomecanik
 * \brief      Reception of the extra fields Webmecanik -> Dolibarr (contacts and third parties)
 */

require_once __DIR__.'/markautomecaniklead.class.php';
require_once __DIR__.'/markautomecaniksync.class.php';
require_once __DIR__.'/markautomecanikpush.class.php';

/**
 * Fills the extrafields of Dolibarr contacts and third parties with the Webmecanik values.
 *
 * The mapping is the one of the push (MarkAutoMecanikPush); a direction is chosen for each field.
 *
 * Rules:
 * - Dolibarr is the reference: only empty extrafields are filled, a value is never overwritten. The
 *   condition is in the UPDATE itself, so a value typed during the synchronisation is kept;
 * - Dolibarr stores an unticked checkbox as NULL, like a checkbox never filled: the checkboxes already
 *   exchanged are remembered (llx_markautomecanik_fieldmark), so that a box unticked by a user is
 *   never ticked again;
 * - values are written in SQL on purpose: no trigger, hence no push back to Webmecanik;
 * - the values of a contact that is not in Dolibarr yet are kept on its lead;
 * - logs contain object ids and field keys only, no personal data.
 */
class MarkAutoMecanikPull
{
	/** @var string[] Extrafield types that can be received. Lists linked to a table and links to an object are exchanged as labels, which do not identify a record; the currency of pricecy is not exchanged. */
	const RECEIVE_TYPES = array(
		'varchar', 'text', 'html', 'mail', 'phone', 'url', 'ip', 'int', 'double', 'price',
		'date', 'datetime', 'boolean', 'select', 'radio', 'checkbox',
	);

	/** @var string[] Types stored in a text column, where an empty string is an empty value too */
	const STRING_TYPES = array('varchar', 'text', 'html', 'mail', 'phone', 'url', 'ip', 'select', 'radio', 'checkbox');

	/** Maximum length (characters) of a text value */
	const MAX_TEXT_LENGTH = 16000;

	/** @var DoliDB */
	public $db;

	/** @var string Last error */
	public $error = '';

	/** @var string Problem to report without making the synchronisation fail */
	public $warning = '';

	/** @var int Number of extrafields filled */
	public $filled = 0;

	/** @var MarkAutoMecanikSync */
	protected $sync;

	/** @var MarkAutoMecanikPush */
	protected $push;

	/** @var array Fields of the Webmecanik companies already read, per company id */
	protected $companyCache = array();

	/** @var array Third parties already filled during this run */
	protected $doneThirdparties = array();

	/** @var bool true when the API account is not allowed to read companies */
	protected $companiesForbidden = false;

	/** @var bool|null Result of isSchemaReady() */
	protected $schemaReady = null;

	/**
	 * Constructor
	 *
	 * @param DoliDB                   $db   Database handler
	 * @param MarkAutoMecanikSync|null $sync Synchronisation service, to share its API client
	 */
	public function __construct($db, $sync = null)
	{
		$this->db = $db;
		$this->sync = ($sync === null ? new MarkAutoMecanikSync($db) : $sync);
		$this->push = new MarkAutoMecanikPush($db);
	}

	// -------------------------------------------------------------------------------------------
	// Configuration
	// -------------------------------------------------------------------------------------------

	/**
	 * Check whether at least one extrafield is received
	 *
	 * @param string $type TYPE_CONTACT, TYPE_THIRDPARTY or empty string for any of them
	 * @return bool
	 */
	public static function isEnabled($type = '')
	{
		$types = ($type === '' ? array_keys(MarkAutoMecanikPush::EXTRAFIELD_CONSTS) : array($type));
		foreach ($types as $t) {
			if (count(self::getReceivedMapping($t)) > 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Mapping of the received extrafields
	 *
	 * @param string $type TYPE_CONTACT or TYPE_THIRDPARTY
	 * @return array Dolibarr key => Webmecanik alias
	 */
	public static function getReceivedMapping($type)
	{
		return array_intersect_key(MarkAutoMecanikPush::getExtrafieldMapping($type), MarkAutoMecanikPush::getExtrafieldDirections($type));
	}

	/**
	 * Check that the column and the table added in 1.4.0 exist (created when the module is re-enabled)
	 *
	 * @return bool
	 */
	public function isSchemaReady()
	{
		if ($this->schemaReady === null) {
			$this->schemaReady = true;
			foreach (array('markautomecanik_lead' => 'wm_extrafields', 'markautomecanik_fieldmark' => 'fieldkey') as $table => $column) {
				$resql = $this->db->query('SELECT '.$column.' FROM '.MAIN_DB_PREFIX.$table.' WHERE 1 = 0');
				if (!$resql) {
					$this->schemaReady = false;
					$this->error = 'Column '.MAIN_DB_PREFIX.$table.'.'.$column.' is missing: disable and re-enable the module to complete its upgrade';
					dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
					break;
				}
				$this->db->free($resql);
			}
		}
		return $this->schemaReady;
	}

	// -------------------------------------------------------------------------------------------
	// Values
	// -------------------------------------------------------------------------------------------

	/**
	 * Convert a Webmecanik value into the value to store in an extrafield column
	 *
	 * @param string $fieldType Extrafield type
	 * @param string $raw       Webmecanik value (values of a multi-select separated by |)
	 * @param array  $options   Options of a select, radio or checkbox extrafield (key => label)
	 * @param int    $size      Size of the extrafield (0 if unknown)
	 * @return string|null Value for the database (dates: see $fieldType), null if empty or not usable
	 */
	public static function normalizeValue($fieldType, $raw, $options = array(), $size = 0)
	{
		if (!is_scalar($raw) || !in_array($fieldType, self::RECEIVE_TYPES, true)) {
			return null;
		}
		$raw = trim((string) $raw);
		if ($raw === '') {
			return null;
		}
		$size = (int) $size;
		$line = MarkAutoMecanikLead::cleanText($raw, 2000);

		switch ($fieldType) {
			case 'boolean':
				// An unticked box is an empty value: it must not prevent a later tick from being received
				return (in_array(strtolower($raw), array('1', 'true', 'yes'), true) ? '1' : null);

			case 'int':
				return ((preg_match('/^-?\d{1,10}(\.0+)?$/', $raw) && abs((float) $raw) <= 2147483647) ? (string) ((int) $raw) : null);

			case 'double':
			case 'price':
				$raw = str_replace(',', '.', $raw);
				return (preg_match('/^-?\d{1,15}(\.\d+)?$/', $raw) ? $raw : null);

			case 'date':
				if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]|$)/', $raw, $reg) || !checkdate((int) $reg[2], (int) $reg[3], (int) $reg[1])) {
					return null;
				}
				return $reg[1].'-'.$reg[2].'-'.$reg[3];

			case 'datetime':
				// Exchanged in UTC, like the push. Returned as a timestamp.
				if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T]\d{2}:\d{2}/', $raw, $reg) || !checkdate((int) $reg[2], (int) $reg[3], (int) $reg[1])) {
					return null;
				}
				try {
					$date = new DateTime($raw, new DateTimeZone('UTC'));
				} catch (Exception $e) {
					return null;
				}
				return (string) $date->getTimestamp();

			case 'select':
			case 'radio':
				return (($line !== '' && array_key_exists($line, $options)) ? $line : null);

			case 'checkbox':
				$keys = array();
				foreach (preg_split('/[|,]/', $line) as $item) {
					$item = trim($item);
					if ($item !== '' && array_key_exists($item, $options)) {
						$keys[$item] = $item;
					}
				}
				$value = implode(',', $keys);
				return (($value !== '' && strlen($value) <= 255) ? $value : null);

			case 'mail':
				$value = strtolower($line);
				return ((strlen($value) <= 128 && MarkAutoMecanikLead::isSafeEmail($value)) ? $value : null);

			case 'phone':
				$value = MarkAutoMecanikLead::cleanPhone($line);
				return (($value !== '' && strlen($value) <= 20) ? $value : null);

			case 'url':
				return ((dol_strlen($line) <= 255 && preg_match('#^https?://[^\s"\'<>]+$#i', $line)) ? $line : null);

			case 'ip':
				return (filter_var($line, FILTER_VALIDATE_IP) !== false ? $line : null);

			case 'text':
			case 'html':
				$max = ($size > 0 ? min($size, self::MAX_TEXT_LENGTH) : self::MAX_TEXT_LENGTH);
				$value = MarkAutoMecanikLead::cleanText(strip_tags($raw), $max, true);
				if ($value === '') {
					return null;
				}
				return ($fieldType === 'html' ? nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8', false)) : $value);

			default:
				// varchar
				$value = MarkAutoMecanikLead::cleanText($raw, ($size > 0 ? min($size, 255) : 255));
				return ($value === '' ? null : $value);
		}
	}

	/**
	 * Keep the values of the received fields only
	 *
	 * @param string $type   TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param array  $fields Webmecanik alias => value
	 * @return array Webmecanik alias => value, without the empty values
	 */
	public static function selectReceived($type, $fields)
	{
		$out = array();
		foreach (self::getReceivedMapping($type) as $alias) {
			if (isset($fields[$alias]) && is_scalar($fields[$alias])) {
				$value = MarkAutoMecanikLead::cleanText($fields[$alias], self::MAX_TEXT_LENGTH, true);
				if ($value !== '') {
					$out[$alias] = $value;
				}
			}
		}
		return $out;
	}

	// -------------------------------------------------------------------------------------------
	// Checkboxes already exchanged
	// -------------------------------------------------------------------------------------------

	/**
	 * Check whether a checkbox of a record was already exchanged with Webmecanik
	 *
	 * @param DoliDB $db   Database handler
	 * @param string $type TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param int    $id   Object id
	 * @param string $key  Extrafield key
	 * @return bool
	 */
	public static function hasMark($db, $type, $id, $key)
	{
		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'markautomecanik_fieldmark';
		$sql .= " WHERE element_type = '".$db->escape($type)."' AND fk_object = ".((int) $id)." AND fieldkey = '".$db->escape($key)."'";
		$resql = $db->query($sql);
		if (!$resql) {
			return true;	// Fail closed: the checkbox is left as it is
		}
		$found = ($db->num_rows($resql) > 0);
		$db->free($resql);
		return $found;
	}

	/**
	 * Remember that a checkbox of a record was exchanged with Webmecanik
	 *
	 * @param DoliDB $db   Database handler
	 * @param string $type TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param int    $id   Object id
	 * @param string $key  Extrafield key
	 * @return bool
	 */
	public static function addMark($db, $type, $id, $key)
	{
		if (self::hasMark($db, $type, $id, $key)) {
			return true;
		}
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'markautomecanik_fieldmark (element_type, fk_object, fieldkey)';
		$sql .= " VALUES ('".$db->escape($type)."', ".((int) $id).", '".$db->escape($key)."')";
		return (bool) $db->query($sql);
	}

	/**
	 * Forget the checkboxes of a deleted record
	 *
	 * @param DoliDB $db   Database handler
	 * @param string $type TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param int    $id   Object id
	 * @return void
	 */
	public static function deleteMarks($db, $type, $id)
	{
		$db->query('DELETE FROM '.MAIN_DB_PREFIX."markautomecanik_fieldmark WHERE element_type = '".$db->escape($type)."' AND fk_object = ".((int) $id));
	}

	/**
	 * Remember the boxes ticked when the reception of a checkbox is enabled: unticked later by a
	 * user, they must not be ticked again by the value still stored in Webmecanik
	 *
	 * @param string $type TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param string $key  Extrafield key (must come from getSyncableExtrafields())
	 * @return bool
	 */
	public function markTickedRecords($type, $key)
	{
		if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $key)) {
			return false;
		}
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'markautomecanik_fieldmark (element_type, fk_object, fieldkey)';
		$sql .= " SELECT '".$this->db->escape($type)."', ef.fk_object, '".$this->db->escape($key)."'";
		$sql .= ' FROM '.MAIN_DB_PREFIX.MarkAutoMecanikPush::LINK_COLUMNS[$type][0].' as ef';
		$sql .= ' WHERE ef.'.$key.' = 1 AND NOT EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'markautomecanik_fieldmark as m';
		$sql .= " WHERE m.element_type = '".$this->db->escape($type)."' AND m.fk_object = ef.fk_object AND m.fieldkey = '".$this->db->escape($key)."')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return false;
		}
		return true;
	}

	// -------------------------------------------------------------------------------------------
	// Writing in Dolibarr
	// -------------------------------------------------------------------------------------------

	/**
	 * Fill the empty extrafields of a contact or a third party
	 *
	 * @param string $type   TYPE_CONTACT or TYPE_THIRDPARTY
	 * @param int    $id     Object id
	 * @param array  $fields Webmecanik alias => value
	 * @return int <0 if KO, number of extrafields filled
	 */
	public function fillObject($type, $id, $fields)
	{
		$id = (int) $id;
		if ($id <= 0 || empty($fields)) {
			return 0;
		}
		$defs = $this->push->getSyncableExtrafields($type);
		$values = array();
		foreach (self::getReceivedMapping($type) as $key => $alias) {
			if (!isset($defs[$key]) || !isset($fields[$alias])) {
				continue;
			}
			$value = self::normalizeValue($defs[$key]['type'], $fields[$alias], $defs[$key]['options'], $defs[$key]['size']);
			if ($value !== null) {
				$values[$key] = $value;
			}
		}
		if (empty($values)) {
			return 0;
		}

		$table = MAIN_DB_PREFIX.MarkAutoMecanikPush::LINK_COLUMNS[$type][0];
		$resql = $this->db->query('SELECT rowid FROM '.$table.' WHERE fk_object = '.$id);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$exists = ($this->db->num_rows($resql) > 0);
		$this->db->free($resql);
		if (!$exists && !$this->db->query('INSERT INTO '.$table.' (fk_object) VALUES ('.$id.')')) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$type.' id='.$id.' '.$this->error, LOG_ERR);
			return -1;
		}

		$nb = 0;
		foreach ($values as $key => $value) {
			$fieldType = $defs[$key]['type'];
			if ($fieldType === 'boolean') {
				if (self::hasMark($this->db, $type, $id, $key)) {
					continue;
				}
				// Marked first: if the update fails, the box stays unticked
				if (!self::addMark($this->db, $type, $id, $key)) {
					continue;
				}
			}
			$empty = $key.' IS NULL';
			if (in_array($fieldType, self::STRING_TYPES, true)) {
				$empty .= ' OR '.$key." = ''";
				if ($fieldType === 'select' && !array_key_exists('0', $defs[$key]['options'])) {
					$empty .= ' OR '.$key." = '0'";	// Empty line of the Dolibarr combo list
				}
			}
			$sqlValue = ($fieldType === 'datetime' ? $this->db->idate((int) $value) : $this->db->escape($value));
			$resql = $this->db->query('UPDATE '.$table.' SET '.$key." = '".$sqlValue."' WHERE fk_object = ".$id.' AND ('.$empty.')');
			if (!$resql) {
				// For example a unique extrafield whose value is already used: the other fields are still filled
				$this->warning = 'Extra field '.$key.' of '.$type.' id='.$id.' could not be filled';
				dol_syslog(__METHOD__.' '.$this->warning, LOG_WARNING);
				continue;
			}
			$nb += (int) $this->db->affected_rows($resql);
		}
		$this->filled += $nb;
		if ($nb > 0) {
			dol_syslog(__METHOD__.' '.$type.' id='.$id.': '.$nb.' extra field(s) filled', LOG_INFO);
		}
		return $nb;
	}

	/**
	 * Dolibarr contact matching a Webmecanik contact: the one linked to it, otherwise the only
	 * contact having its email (several contacts with the same email: none is chosen)
	 *
	 * @param int    $wmContactId Webmecanik contact id
	 * @param string $email       Email
	 * @return array|null array('id' => int, 'socid' => int), null if none
	 */
	public function findContact($wmContactId, $email)
	{
		$wmContactId = (int) $wmContactId;
		$base = 'SELECT p.rowid, p.fk_soc FROM '.MAIN_DB_PREFIX.'socpeople as p';
		$base .= ' LEFT JOIN '.MAIN_DB_PREFIX.'socpeople_extrafields as ef ON ef.fk_object = p.rowid';
		$base .= ' WHERE p.entity IN ('.getEntity('contact').') AND p.statut = 1';
		$conditions = array();
		if ($wmContactId > 0) {
			$conditions[] = ' AND ef.mautic_contact_id = '.$wmContactId;
		}
		if ((string) $email !== '') {
			$conditions[] = " AND p.email = '".$this->db->escape($email)."' AND (ef.mautic_contact_id IS NULL OR ef.mautic_contact_id = 0)";
		}
		foreach ($conditions as $condition) {
			$resql = $this->db->query($base.$condition.$this->db->plimit(2));
			if (!$resql) {
				$this->error = $this->db->lasterror();
				dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
				return null;
			}
			$nb = $this->db->num_rows($resql);
			$obj = ($nb === 1 ? $this->db->fetch_object($resql) : null);
			$this->db->free($resql);
			if ($obj) {
				return array('id' => (int) $obj->rowid, 'socid' => (int) $obj->fk_soc);
			}
			if ($nb > 1) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Fill the Dolibarr contact (and its third party) matching a Webmecanik contact
	 *
	 * @param int    $wmContactId Webmecanik contact id
	 * @param string $email       Email
	 * @param array  $fields      Webmecanik alias => value
	 * @return int <0 if KO, number of extrafields filled
	 */
	public function receiveContact($wmContactId, $email, $fields)
	{
		$contact = $this->findContact($wmContactId, $email);
		if ($contact === null) {
			return 0;
		}
		$nb = $this->fillObject(MarkAutoMecanikPush::TYPE_CONTACT, $contact['id'], $fields);
		if ($nb < 0) {
			return -1;
		}
		if ($contact['socid'] > 0 && !isset($this->doneThirdparties[$contact['socid']]) && self::isEnabled(MarkAutoMecanikPush::TYPE_THIRDPARTY)) {
			// Only a third party already linked to a Webmecanik company: no guess on the company
			$companyId = $this->push->getLinkedId(MarkAutoMecanikPush::TYPE_THIRDPARTY, $contact['socid']);
			if ($companyId > 0) {
				$company = $this->getCompanyFields($companyId);
				if ($company === null) {
					return -1;
				}
				$res = $this->fillObject(MarkAutoMecanikPush::TYPE_THIRDPARTY, $contact['socid'], $company);
				if ($res < 0) {
					return -1;
				}
				$nb += $res;
			}
			$this->doneThirdparties[$contact['socid']] = true;
		}
		return $nb;
	}

	// -------------------------------------------------------------------------------------------
	// Webmecanik companies
	// -------------------------------------------------------------------------------------------

	/**
	 * Call the API to read companies. A missing company or permission is not an error of the
	 * synchronisation: it would be retried for ever and block the import of the leads.
	 *
	 * @param string $path API path
	 * @return array|null Answer (empty array if not found or not allowed), null if KO
	 */
	protected function requestCompanies($path)
	{
		if ($this->companiesForbidden) {
			return array();
		}
		$client = $this->sync->getClient();
		$res = $client->request('GET', $path);
		if ($res !== null) {
			return $res;
		}
		if ($client->lastHttpCode === 403) {
			$this->companiesForbidden = true;
			$this->warning = 'the Webmecanik API account is not allowed to read companies, third party fields not received';
			dol_syslog(__METHOD__.' '.$this->warning, LOG_WARNING);
			return array();
		}
		if ($client->lastHttpCode === 404) {
			return array();
		}
		$this->error = $client->error;
		return null;
	}

	/**
	 * Received fields of a Webmecanik company (read once per run)
	 *
	 * @param int $companyId Webmecanik company id
	 * @return array|null Webmecanik alias => value, null if KO
	 */
	public function getCompanyFields($companyId)
	{
		$companyId = (int) $companyId;
		if (!array_key_exists($companyId, $this->companyCache)) {
			$res = $this->requestCompanies('/api/companies/'.$companyId);
			if ($res === null) {
				return null;
			}
			$company = (isset($res['company']) && is_array($res['company'])) ? $res['company'] : array();
			$this->companyCache[$companyId] = self::selectReceived(MarkAutoMecanikPush::TYPE_THIRDPARTY, MarkAutoMecanikSync::flattenFields($company, true));
		}
		return $this->companyCache[$companyId];
	}

	/**
	 * Main company in the list of the companies of a contact: the one flagged as primary, or the only one
	 *
	 * @param array $companies Companies returned by the API
	 * @return int 0 if it cannot be determined
	 */
	public static function pickPrimaryCompany($companies)
	{
		$ids = array();
		foreach ((array) $companies as $company) {
			if (!is_array($company)) {
				continue;
			}
			$id = (int) (isset($company['company_id']) ? $company['company_id'] : (isset($company['id']) ? $company['id'] : 0));
			if ($id <= 0) {
				continue;
			}
			if (!empty($company['is_primary'])) {
				return $id;
			}
			$ids[$id] = $id;
		}
		return (count($ids) === 1 ? (int) reset($ids) : 0);
	}

	// -------------------------------------------------------------------------------------------
	// Leads
	// -------------------------------------------------------------------------------------------

	/**
	 * Keep the received values on a lead, then fill the contact and third party already linked to it
	 *
	 * @param int   $leadId      Lead id
	 * @param int   $wmContactId Webmecanik contact id
	 * @param array $fields      Webmecanik alias => value of the contact
	 * @return int <0 if KO, number of extrafields filled
	 */
	public function receiveLead($leadId, $wmContactId, $fields)
	{
		$error = 0;
		$stored = $this->getLeadFields($leadId);
		$new = self::selectReceived(MarkAutoMecanikPush::TYPE_CONTACT, $fields);
		$stored[MarkAutoMecanikPush::TYPE_CONTACT] = array_merge($stored[MarkAutoMecanikPush::TYPE_CONTACT], $new);

		if (self::isEnabled(MarkAutoMecanikPush::TYPE_THIRDPARTY)) {
			$res = $this->requestCompanies('/api/contacts/'.((int) $wmContactId).'/companies');
			$companyId = ($res === null ? 0 : self::pickPrimaryCompany(isset($res['companies']) ? $res['companies'] : array()));
			$company = ($companyId > 0 ? $this->getCompanyFields($companyId) : array());
			if ($res === null || $company === null) {
				$error++;	// The fields of the contact are stored anyway
			} elseif ($companyId > 0) {
				if ($stored['company_id'] !== $companyId) {
					$stored[MarkAutoMecanikPush::TYPE_THIRDPARTY] = array();
				}
				$stored['company_id'] = $companyId;
				$stored[MarkAutoMecanikPush::TYPE_THIRDPARTY] = array_merge($stored[MarkAutoMecanikPush::TYPE_THIRDPARTY], $company);
			}
		}

		if (!empty($stored[MarkAutoMecanikPush::TYPE_CONTACT]) || !empty($stored[MarkAutoMecanikPush::TYPE_THIRDPARTY])) {
			$json = json_encode($stored);
			$sql = 'UPDATE '.MAIN_DB_PREFIX."markautomecanik_lead SET wm_extrafields = '".$this->db->escape($json)."'";
			$sql .= ' WHERE rowid = '.((int) $leadId).' AND date_anonymized IS NULL';
			if ($json === false || !$this->db->query($sql)) {
				$this->error = ($json === false ? 'Unable to encode the received fields' : $this->db->lasterror());
				dol_syslog(__METHOD__.' lead id='.((int) $leadId).' '.$this->error, LOG_ERR);
				return -1;
			}
		}
		$nb = $this->applyLead($leadId);
		return ($error ? -1 : $nb);
	}

	/**
	 * Values received from Webmecanik and kept on a lead
	 *
	 * @param int $leadId Lead id
	 * @return array array('contact' => array(alias => value), 'thirdparty' => array(alias => value), 'company_id' => int)
	 */
	public function getLeadFields($leadId)
	{
		$json = '';
		if ($this->isSchemaReady()) {
			$resql = $this->db->query('SELECT wm_extrafields FROM '.MAIN_DB_PREFIX.'markautomecanik_lead WHERE rowid = '.((int) $leadId));
			if ($resql) {
				$obj = $this->db->fetch_object($resql);
				$json = ($obj ? (string) $obj->wm_extrafields : '');
				$this->db->free($resql);
			}
		}
		return self::parseLeadFields($json);
	}

	/**
	 * Decode the values kept on a lead
	 *
	 * @param string $json JSON
	 * @return array See getLeadFields()
	 */
	public static function parseLeadFields($json)
	{
		$data = json_decode((string) $json, true);
		$out = array('company_id' => (is_array($data) && isset($data['company_id']) ? (int) $data['company_id'] : 0));
		foreach (array(MarkAutoMecanikPush::TYPE_CONTACT, MarkAutoMecanikPush::TYPE_THIRDPARTY) as $type) {
			$out[$type] = (is_array($data) && isset($data[$type]) && is_array($data[$type])) ? array_filter($data[$type], 'is_string') : array();
		}
		return $out;
	}

	/**
	 * Fill the contact and the third party linked to a lead with the values kept on it
	 *
	 * @param int       $leadId Lead id
	 * @param User|null $user   User doing the action: only the records this user may modify are filled.
	 *                          null for the synchronisation
	 * @return int <0 if KO, number of extrafields filled
	 */
	public function applyLead($leadId, $user = null)
	{
		if (!self::isEnabled() || !$this->isSchemaReady()) {
			return 0;
		}
		$resql = $this->db->query('SELECT fk_soc, fk_socpeople, wm_extrafields FROM '.MAIN_DB_PREFIX.'markautomecanik_lead WHERE rowid = '.((int) $leadId).' AND date_anonymized IS NULL');
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			return 0;
		}
		$stored = self::parseLeadFields((string) $obj->wm_extrafields);
		$contactId = (int) $obj->fk_socpeople;
		$socid = (int) $obj->fk_soc;
		if ($user !== null) {
			if (!$user->hasRight('societe', 'contact', 'creer') || !MarkAutoMecanikLead::userCanReadContact($this->db, $user, $contactId)) {
				$contactId = 0;
			}
			if (!$user->hasRight('societe', 'creer') || !MarkAutoMecanikLead::userCanReadThirdparty($this->db, $user, $socid)) {
				$socid = 0;
			}
		}
		$nbContact = $this->fillObject(MarkAutoMecanikPush::TYPE_CONTACT, $contactId, $stored[MarkAutoMecanikPush::TYPE_CONTACT]);
		$nbSoc = 0;
		if ($socid > 0 && !empty($stored[MarkAutoMecanikPush::TYPE_THIRDPARTY])) {
			// The third party may already be linked to another Webmecanik company
			$companyId = $this->push->getLinkedId(MarkAutoMecanikPush::TYPE_THIRDPARTY, $socid);
			if ($companyId <= 0 || $companyId === $stored['company_id']) {
				$nbSoc = $this->fillObject(MarkAutoMecanikPush::TYPE_THIRDPARTY, $socid, $stored[MarkAutoMecanikPush::TYPE_THIRDPARTY]);
			}
		}
		return (($nbContact < 0 || $nbSoc < 0) ? -1 : $nbContact + $nbSoc);
	}

	/**
	 * Fill a contact just created in Dolibarr with the values kept on the last lead having its email
	 *
	 * @param int    $contactId Contact id
	 * @param string $email     Email of the contact
	 * @return int <0 if KO, number of extrafields filled
	 */
	public function applyLeadToNewContact($contactId, $email)
	{
		global $conf;

		$email = strtolower(trim((string) $email));
		if ($email === '' || !self::isEnabled(MarkAutoMecanikPush::TYPE_CONTACT) || !$this->isSchemaReady()) {
			return 0;
		}
		$sql = 'SELECT wm_extrafields FROM '.MAIN_DB_PREFIX.'markautomecanik_lead';
		$sql .= " WHERE email = '".$this->db->escape($email)."' AND entity = ".((int) $conf->entity);
		$sql .= ' AND wm_extrafields IS NOT NULL AND date_anonymized IS NULL ORDER BY rowid DESC'.$this->db->plimit(1);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			return 0;
		}
		$stored = self::parseLeadFields((string) $obj->wm_extrafields);
		return $this->fillObject(MarkAutoMecanikPush::TYPE_CONTACT, $contactId, $stored[MarkAutoMecanikPush::TYPE_CONTACT]);
	}

	/**
	 * Values kept on a lead, ready to be displayed (not escaped)
	 *
	 * @param int $leadId Lead id
	 * @return array List of array('type' => string, 'label' => string, 'value' => string, 'usable' => bool)
	 */
	public function getLeadFieldsForDisplay($leadId)
	{
		global $langs;

		$out = array();
		if (!self::isEnabled()) {
			return $out;
		}
		$stored = $this->getLeadFields($leadId);
		foreach (array(MarkAutoMecanikPush::TYPE_CONTACT, MarkAutoMecanikPush::TYPE_THIRDPARTY) as $type) {
			$defs = $this->push->getSyncableExtrafields($type);
			foreach (self::getReceivedMapping($type) as $key => $alias) {
				if (!isset($defs[$key]) || !isset($stored[$type][$alias])) {
					continue;
				}
				$raw = $stored[$type][$alias];
				$fieldType = $defs[$key]['type'];
				$value = self::normalizeValue($fieldType, $raw, $defs[$key]['options'], $defs[$key]['size']);
				$display = $raw;
				if ($fieldType === 'boolean') {
					$display = $langs->trans($value === '1' ? 'Yes' : 'No');
				} elseif ($value !== null && $fieldType === 'date') {
					$display = dol_print_date(dol_mktime(12, 0, 0, (int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)), 'day');
				} elseif ($value !== null && $fieldType === 'datetime') {
					$display = dol_print_date((int) $value, 'dayhour', 'tzuser');
				} elseif ($value !== null && in_array($fieldType, array('select', 'radio', 'checkbox'), true)) {
					$labels = array();
					foreach (explode(',', $value) as $item) {
						$labels[] = explode('|', (string) $defs[$key]['options'][$item])[0];
					}
					$display = implode(', ', $labels);
				}
				$out[] = array('type' => $type, 'label' => $defs[$key]['label'], 'value' => $display, 'usable' => ($value !== null || $fieldType === 'boolean'));
			}
		}
		return $out;
	}
}
