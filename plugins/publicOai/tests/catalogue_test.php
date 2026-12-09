<?php
/** Synthetic native boundaries: no installation bootstrap, records, or network. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
define('__CA_ACL_READONLY_ACCESS__', 1);
define('__CA_ACL_NO_ACCESS__', 0);
define('__CA_ACL_EDIT_DELETE_ACCESS__', 3);
define('__CA_BUNDLE_ACCESS_READONLY__', 1);
function caGetOption($key, $options, $default=null) { return $options[$key] ?? $default; }
function caACLIsEnabled($model, $options=[]) { return true; }
function caDontEnforceACLForAdministrators($user) { return $user instanceof ca_users && $user->canDoAction('is_administrator'); }
function caSourceAccessControlIsEnabled($model) { return Configuration::$sourceChecking; }
function caGetMediaIconForSize($code, $width, $height) { return false; }

// Use the real BaseModel media API; SearchResult-only APIs must not be stubbed here.
$reference = getenv('PROVIDENCE_REFERENCE_ROOT') ?: dirname(__DIR__, 4).'/providence';
$baseSource = file_get_contents($reference.'/app/lib/BaseModel.php');
$mediaMethods = '';
foreach (['getMediaInfo', 'getMediaUrl'] as $method) {
	if (!preg_match('/\tpublic function\s+&?'.preg_quote($method, '/').'\(.*?(?=\n\t(?:\/\*\*|# -))/s', $baseSource, $match)) {
		throw new RuntimeException('Trusted native model media method was not found: '.$method);
	}
	$mediaMethods .= $match[0];
}
eval('trait NativeModelMedia { '.$mediaMethods.' }');
class Configuration {
	public static $typeChecking = false, $sourceChecking = false;
	public static function load($path=null) { return new self(); }
	public function get($key) { return $key === 'default_item_access_level' ? 1 : ($key === 'perform_type_access_checking' && self::$typeChecking); }
}
class SyntheticResult {
	private $rows; private $position = -1;
	public function __construct(array $rows) { $this->rows = $rows; }
	public function nextRow() { return isset($this->rows[++$this->position]); }
	public function getRow() { return $this->rows[$this->position]; }
	public function get($field) { return $this->getRow()[$field] ?? null; }
}
class Db {
	public static $pdo;
	public function query($sql, ...$params) {
		if (count($params) === 1 && is_array($params[0])) { $params = $params[0]; }
		// Native 2.0.12's batched ACL query expands IN (?) array parameters.
		$parts = explode('?', $sql); $prepared = array_shift($parts); $bindings = [];
		foreach ($params as $parameter) {
			$values = is_array($parameter) ? $parameter : [$parameter];
			$prepared .= $values ? join(',', array_fill(0, count($values), '?')) : 'NULL';
			$prepared .= array_shift($parts); $bindings = array_merge($bindings, $values);
		}
		$statement = self::$pdo->prepare($prepared); $statement->execute($bindings);
		return new SyntheticResult($statement->fetchAll(PDO::FETCH_ASSOC));
	}
	public function numErrors() { return 0; }
}
class ca_users {
	private $id; public static $denied = [], $deniedTypes = [], $deniedSources = [];
	public function __construct($id=0) { $this->id = $id; }
	public function getPrimaryKey() { return $this->id; }
	public function getDb() { return new Db(); }
	public function getUserGroups() { return []; }
	public function canDoAction($action) { return $action === 'is_administrator' && $this->id === 99; }
	public function getBundleAccessLevel($table, $bundle) { return in_array($table.'.'.$bundle, self::$denied, true) ? 0 : 1; }
	public function getTypeAccessLevel($table, $type) { return in_array($table.'.'.$type, self::$deniedTypes, true) ? 0 : 1; }
	public function getSourceAccessLevel($table, $source) { return in_array($table.'.'.$source, self::$deniedSources, true) ? 0 : 1; }
}
class Datamodel {
	public const TABLES = ['ca_objects' => 57, 'ca_object_representations' => 56, 'ca_entities' => 20,
		'ca_places' => 72, 'ca_collections' => 13, 'ca_list_items' => 33, 'ca_lists' => 32];
	public static function getInstanceByTableName($table, $cache=false) { $class = 'Synthetic_'.$table; return new $class($table); }
	public static function getInstance($number, $cache=false) { return self::getInstanceByTableName(array_search($number, self::TABLES, true)); }
}
/** Native explicit result sets read named rows without the model's cached ACL-filtered search. */
class SyntheticDescriptiveResult {
	public static $created = [], $reads = [];
	private $table, $ids, $id;
	public function __construct(string $table, array $ids) {
		$this->table = $table; $this->ids = $ids;
		self::$created[] = [$table, $ids];
	}
	public function nextHit() { $this->id = array_shift($this->ids); return isset(SyntheticModel::$records[$this->table][$this->id]); }
	public function get($field, $options=[]) {
		self::$reads[] = [$this->table, $this->id, $field];
		$field = preg_replace('/^'.preg_quote($this->table, '/').'\./', '', $field);
		return SyntheticModel::$records[$this->table][$this->id][$field] ?? null;
	}
}
class SyntheticModel {
	use NativeModelMedia;
	public static $records = [];
	public static $loadedWithCurrentUser = 0;
	public static $blankLabelText = 'BLANK';
	public static $implicitMetadataReads = [];
	public static $typeNameReads = 0;
	private $table; private $id;
	private $aclDisabled = false;
	public function __construct($table) { $this->table = $table; }
	public function disableACL($disabled=true) { $this->aclDisabled = $disabled; }
	public function load($id) {
		if (!$this->aclDisabled) { self::$loadedWithCurrentUser++; return false; }
		$this->id = $id; return isset(self::$records[$this->table][$id]);
	}
	public function tableName() { return $this->table; }
	public function tableNum() { return Datamodel::TABLES[$this->table]; }
	public function getPrimaryKey() { return $this->id; }
	public function getDb() { return new Db(); }
	public function getAppConfig() { return new Configuration(); }
	public function hasField($field) { return in_array($field, ['access', 'deleted', 'type_id', 'source_id', 'idno', 'list_id', 'list_code', 'original_filename'], true); }
	public function hasElement($field) {
		foreach (array_keys(self::$records[$this->table][$this->id]) as $key) {
			if ($key === $field || strpos($key, $field.'.') === 0) { return true; }
		}
		return false;
	}
	public function get($field, $options=[]) {
		$field = preg_replace('/^'.preg_quote($this->table, '/').'\./', '', $field);
		if ($field === 'type_id') {
			return !empty($options['convertCodesToDisplayText'])
				? (self::$records[$this->table][$this->id]['type_name'] ?? 'Still image')
				: (self::$records[$this->table][$this->id]['type_id'] ?? 1);
		}
		if ($field === 'media') {
			$descriptor = self::$records[$this->table][$this->id]['media_descriptor'] ?? null;
			if (!is_array($descriptor)) { return []; }
			foreach (self::$records[$this->table][$this->id]['media_urls'] ?? [] as $version => $url) {
				$descriptor[$version]['EXTERNAL_URL'] = $url;
			}
			return [$descriptor];
		}
		if (!$this->hasField(explode('.', $field)[0]) && !in_array($field, ['modified', 'type_name', 'type_code'], true)) {
			// Providence load() may cache an empty, account-ACL-filtered search result
			// even though disableACL(true) allowed the model's intrinsic row to load.
			self::$implicitMetadataReads[] = [$this->table, $this->id, $field];
			return null;
		}
		return self::$records[$this->table][$this->id][$field] ?? null;
	}
	public static function createResultSet($ids) { return new SyntheticDescriptiveResult(static::TABLE, $ids); }
	public function getLastChangeTimestamp() { return ['timestamp' => (int)$this->get('modified')]; }
	public function getTypeName() { self::$typeNameReads++; return null; }
	public function getTypeCode() { return $this->get('type_code') ?: 'still_image'; }
	public function getTypeID() { return 1; }
	public function getSourceFieldName() { return 'source_id'; }
}
class Synthetic_ca_objects extends SyntheticModel { public const TABLE = 'ca_objects'; }
class Synthetic_ca_object_representations extends SyntheticModel { public const TABLE = 'ca_object_representations'; }
class Synthetic_ca_entities extends SyntheticModel { public const TABLE = 'ca_entities'; }
class Synthetic_ca_places extends SyntheticModel { public const TABLE = 'ca_places'; }
class Synthetic_ca_collections extends SyntheticModel { public const TABLE = 'ca_collections'; }
class Synthetic_ca_list_items extends SyntheticModel { public const TABLE = 'ca_list_items'; }
class Synthetic_ca_lists extends SyntheticModel { public const TABLE = 'ca_lists'; }
function caGetBlankLabelText($table=null) { return SyntheticModel::$blankLabelText; }

// Execute the native anonymous/world ACL implementation against SQLite.
$source = file_get_contents($reference.'/app/models/ca_acl.php');
if (!preg_match('/\tpublic static function accessForRow\(.*?(?=\n\t# -)/s', $source, $match)) {
	throw new RuntimeException('Trusted native ACL method was not found.');
}
$aclMethods = $match[0];
if (preg_match('/\tpublic static function accessForRows\(.*?(?=\n\t# -)/s', $source, $match)) { $aclMethods .= $match[0]; }
eval('class ca_acl { public static $s_acl_access_value_cache = []; '.$aclMethods.'}');
require_once __DIR__.'/../lib/Catalogue.php';
use TADL\PublicOai\Catalogue;

$checks = 0;
function check($condition, string $message): void {
	global $checks;
	if (!$condition) { throw new RuntimeException($message); }
	$checks++;
}
$modelSource = $baseSource.file_get_contents($reference.'/app/lib/BaseModelWithAttributes.php').file_get_contents($reference.'/app/lib/LabelableBaseModelWithAttributes.php').file_get_contents($reference.'/app/lib/BundlableLabelableBaseModelWithAttributes.php');
foreach (['load', 'disableACL', 'hasField', 'hasElement', 'get', 'getDb', 'getLastChangeTimestamp', 'getTypeCode', 'getTypeID', 'getSourceFieldName', 'getPrimaryKey', 'tableName', 'tableNum', 'createResultSet'] as $method) {
	check((bool)preg_match('/function\s+&?'.preg_quote($method, '/').'\s*\(/', $modelSource), 'Catalogue method exists on trusted native models: '.$method);
}
function configuration(): array {
	return ['enable' => true, 'provider_key' => 'objects', 'public_base_url' => 'https://catalogue.example.org',
		'media_base_url' => 'https://media.example.org', 'allowed_media_hosts' => ['media.example.org'], 'repository_name' => 'Example Archive', 'item_acl_policy' => 'native'];
}
function fixture(): void {
	ca_users::$denied = []; ca_acl::$s_acl_access_value_cache = [];
	ca_users::$deniedTypes = ca_users::$deniedSources = [];
	Configuration::$typeChecking = Configuration::$sourceChecking = false;
	SyntheticDescriptiveResult::$created = SyntheticDescriptiveResult::$reads = [];
	SyntheticModel::$implicitMetadataReads = [];
	SyntheticModel::$typeNameReads = 0;
	SyntheticModel::$loadedWithCurrentUser = 0;
	SyntheticModel::$blankLabelText = 'BLANK';
	Db::$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
	Db::$pdo->exec('CREATE TABLE ca_acl (table_num INTEGER,row_id INTEGER,user_id INTEGER,group_id INTEGER,access INTEGER);
		CREATE TABLE ca_objects_x_object_representations (relation_id INTEGER,object_id INTEGER,representation_id INTEGER,is_primary INTEGER,rank INTEGER);
		CREATE TABLE ca_objects_x_entities (relation_id INTEGER,object_id INTEGER,entity_id INTEGER,type_id INTEGER,rank INTEGER);
		CREATE TABLE ca_objects_x_places (relation_id INTEGER,object_id INTEGER,place_id INTEGER,type_id INTEGER,rank INTEGER);
		CREATE TABLE ca_objects_x_collections (relation_id INTEGER,object_id INTEGER,collection_id INTEGER,type_id INTEGER,rank INTEGER);
		CREATE TABLE ca_objects_x_vocabulary_terms (relation_id INTEGER,object_id INTEGER,item_id INTEGER,type_id INTEGER,rank INTEGER);
		CREATE TABLE ca_objects_x_objects (relation_id INTEGER,object_left_id INTEGER,object_right_id INTEGER,type_id INTEGER,rank INTEGER);
		CREATE TABLE ca_relationship_types (type_id INTEGER,type_code TEXT);
		INSERT INTO ca_relationship_types VALUES (1,"creator"),(2,"part_of"),(3,"depicts");
		INSERT INTO ca_objects_x_object_representations VALUES (1,100,200,1,0),(2,100,201,0,1),(3,100,202,0,2),(4,101,201,1,0),(5,103,200,1,0),(6,104,200,1,0),(7,105,200,1,0);
		INSERT INTO ca_objects_x_entities VALUES (1,100,300,1,0),(2,100,301,1,1),(3,100,302,1,2);
		INSERT INTO ca_objects_x_places VALUES (1,100,400,3,0);
		INSERT INTO ca_objects_x_collections VALUES (1,100,500,2,0);
		INSERT INTO ca_objects_x_vocabulary_terms VALUES (1,100,600,3,0),(2,100,601,3,1);
		INSERT INTO ca_objects_x_objects VALUES (1,100,102,3,0);
		INSERT INTO ca_acl VALUES (57,104,NULL,NULL,0),(20,302,NULL,NULL,0),(20,302,99,NULL,3);');
	$public = ['access' => 1, 'deleted' => 0, 'source_id' => 7, 'modified' => 100];
	$object = $public + ['idno' => 'EX.001', 'omeka_id' => 77, 'preferred_labels.name' => ['Example photograph'],
		'nonpreferred_labels.name' => ['Alternate title'], 'description' => ['<p>Public description.</p>'],
		'date' => [100 => [1 => ['dates_value' => 'circa 1940', 'dc_dates_types' => 'Inclusive'], 2 => ['dates_value' => '1942', 'dc_dates_types' => 'Created']]],
		'language' => ['English'], 'subjects_text' => ['Free-text subject'], 'lcsh_terms' => ['Public heading'],
		'description_source' => ['Example catalogue'], 'coverageNotes' => ['Northern region'],
		'dimensions.dimensions_text' => ['20 x 30 cm'], 'dimensions.dimensions_height' => ['20 cm'],
		'dimensions.dimensions_width' => ['30 cm'], 'rights.rightsText' => ['Example use statement'],
		'external_link.url_entry' => ['https://reference.example.org/resource'], 'internal_notes' => 'SECRET staff notes'];
	SyntheticModel::$records = [
		'ca_objects' => [100 => $object, 101 => $public, 102 => $public + ['preferred_labels.name' => 'Related public object'],
			103 => array_replace($object, ['access' => 0]), 104 => $object, 105 => array_replace($object, ['deleted' => 1])],
		'ca_object_representations' => [
			200 => $public + ['preferred_labels.name' => 'Public original', 'original_filename' => 'synthetic-upload.tif', 'media_caption' => ['Public caption.'], 'media_descriptor' => ['original' => ['FILENAME' => 'public.tif'], 'thumbnail' => ['FILENAME' => 'thumb.jpg'], 'INPUT' => ['MIMETYPE' => 'image/tiff']], 'media_urls' => ['original' => 'https://media.example.org/media/public.tif', 'thumbnail' => 'https://media.example.org/media/thumb.jpg']],
			201 => array_replace($public, ['access' => 0, 'modified' => 600, 'preferred_labels.name' => 'SECRET paired JPEG', 'media_descriptor' => ['original' => ['FILENAME' => 'copy.jpg']], 'media_urls' => ['original' => 'https://media.example.org/media/private.jpg']]),
			202 => array_replace($public, ['deleted' => 1, 'modified' => 500])],
		'ca_entities' => [300 => $public + ['preferred_labels.displayname' => 'Fictional Creator', 'type_code' => 'ind'],
			301 => array_replace($public, ['access' => 0, 'modified' => 700, 'preferred_labels.displayname' => 'SECRET person']),
			302 => $public + ['preferred_labels.displayname' => 'SECRET ACL person']],
		'ca_places' => [400 => $public + ['preferred_labels.name' => 'Fictional place']],
		'ca_collections' => [500 => $public + ['preferred_labels.name' => 'Example collection', 'idno' => 'COLL.001']],
		'ca_list_items' => [600 => $public + ['preferred_labels.name_plural' => 'Example subjects', 'list_id' => 800],
			601 => array_replace($public, ['access' => 0, 'preferred_labels.name_plural' => 'SECRET subject', 'list_id' => 800])],
		'ca_lists' => [800 => ['list_code' => 'subject_terms']]
	];
}
fixture();
$anonymousRequest = (object)['user' => new ca_users()];
$staffRequest = (object)['user' => new ca_users(99)];
$GLOBALS['AUTH_CURRENT_USER_ID'] = 99;
$record = (new Catalogue(configuration(), $staffRequest))->record(100);
check($record !== null, 'A public object with a usable public representation is eligible');
check(count($record['media']) === 1 && $record['media'][0]['url'] === 'https://media.example.org/media/public.tif', 'Only public nondeleted representations produce file links');
check($record['preview_urls'] === ['https://media.example.org/media/thumb.jpg'], 'Preview comes from a public representation');
check($record['media'][0]['caption'] === 'Public caption.', 'Public descriptive representation captions are retained');
check($record['media'][0]['context_url'] === 'https://catalogue.example.org/Detail/objects/100?representation_id=200', 'Representation viewer link uses the public object route');
check($record['landing_url'] === 'https://catalogue.example.org/Detail/objects/100', 'Landing URL comes from canonical configured base');
check($record['description'] === ['Public description.'], 'Descriptive HTML becomes plain text');
check($record['modified'] === 700, 'Now-private dependencies still advance the public export datestamp');
check($record['names'] === [['name' => 'Fictional Creator', 'type' => 'ind', 'roles' => ['creator']]], 'Public names retain roles and anonymous ACLs exclude staff-only records');
check(!str_contains(json_encode($record), 'SECRET'), 'Private records and staff fields never enter the public DTO');
check($record['dates'] === [['value' => 'circa 1940', 'type' => 'Inclusive'], ['value' => '1942', 'type' => 'Created']], 'Date text, repeats and type stay aligned');
check($record['physical']['extent'] === ['20 x 30 cm', 'Height: 20 cm', 'Width: 30 cm'], 'Textual and structured physical dimensions are preserved');
check($record['type'] === 'still_image' && $record['genre'] === ['Still image'], 'Resource type code and public type label remain distinct');
check(count(array_filter($record['relations'], static fn($link) => ($link['type'] ?? '') === 'depicts')) === 1, 'Native related-object relationship semantics are retained');
check($record['notes'][0]['type'] === 'source of description', 'Source of description is not mislabeled as resource source');
check((new Catalogue(configuration(), $anonymousRequest))->record(100) === $record, 'Authenticated staff and anonymous requests receive identical public metadata');
check($GLOBALS['AUTH_CURRENT_USER_ID'] === 99 && $staffRequest->user->getPrimaryKey() === 99, 'Reading public metadata never mutates request or authentication state');
check(SyntheticModel::$loadedWithCurrentUser === 0, 'Candidate loads do not borrow or depend on the signed-in editor rights');
foreach ([101, 103, 104, 105, 999, 0] as $id) {
	check((new Catalogue(configuration(), $staffRequest))->record($id) === null, 'Private-only media, private/deleted/ACL-denied/missing objects are excluded: '.$id);
}
$publicFlags = configuration(); $publicFlags['item_acl_policy'] = 'public_flags';
check((new Catalogue($publicFlags))->record(104) !== null, 'Explicit public-flags policy permits public objects whose backend staff ACL denies anonymous access');
foreach ([101, 103, 105] as $id) { check((new Catalogue($publicFlags))->record($id) === null, 'Public-flags policy still excludes private/deleted objects and private-only representations: '.$id); }
$flaggedRecord = (new Catalogue($publicFlags, $staffRequest))->record(100);
check((new Catalogue($publicFlags, $anonymousRequest))->record(100) === $flaggedRecord, 'Explicit public-flags policy remains independent of signed-in account');
ca_users::$denied = ['ca_object_representations.media'];
check((new Catalogue(configuration()))->record(100) === null, 'Denied representation media bundle excludes the object');
ca_users::$denied = ['ca_objects.description', 'ca_objects.ca_entities'];
$restricted = (new Catalogue(configuration()))->record(100);
check($restricted['description'] === [] && $restricted['names'] === [], 'Denied descriptive and relationship bundles are omitted');
ca_users::$denied = ['ca_object_representations.media_caption'];
check((new Catalogue(configuration()))->record(100)['media'][0]['caption'] === '', 'Denied caption bundle does not export its text');
ca_users::$denied = [];
foreach (['http://media.example.org/media/public.tif', 'https://other.example.org/media/public.tif',
	'https://staff:secret@media.example.org/media/public.tif', 'javascript:alert(1)', '//media.example.org/media/public.tif',
	'https://media.example.org:444/media/public.tif', 'https://media.example.org/media/../private.tif',
	'https://media.example.org/media/%2e%2e/private.tif', "https://media.example.org/media/bad\nname.tif"] as $url) {
	SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = $url;
	check((new Catalogue(configuration()))->record(100) === null, 'Unsafe or unapproved media URL cannot make an object eligible');
}
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = '/media/public.tif';
check((new Catalogue(configuration()))->record(100)['media'][0]['url'] === 'https://media.example.org/media/public.tif', 'Relative native media paths use the configured media base');
SyntheticModel::$records['ca_object_representations'][200]['media_descriptor']['original']['USE_ICON'] = true;
SyntheticModel::$records['ca_object_representations'][200]['media_descriptor']['original']['WIDTH'] = 100;
SyntheticModel::$records['ca_object_representations'][200]['media_descriptor']['original']['HEIGHT'] = 100;
check((new Catalogue(configuration()))->record(100) === null, 'An icon does not count as usable original media');
unset(SyntheticModel::$records['ca_object_representations'][200]['media_descriptor']['original']['USE_ICON']);
Db::$pdo->exec('DELETE FROM ca_objects_x_object_representations WHERE object_id = 100');
check((new Catalogue(configuration()))->record(100) === null, 'Removing representation relationships removes object eligibility');
fixture();
SyntheticModel::$records['ca_objects'][100]['external_link.url_entry'] = ['https://staff:secret@example.org/item', 'file:///private/report', 'https://127.0.0.1/private', 'https://intranet.local/private', 'https://reference.example.org/public'];
$links = (new Catalogue(configuration()))->record(100)['relations'];
check(count(array_filter($links, static fn($link) => ($link['url'] ?? '') === 'https://reference.example.org/public')) === 1 && !str_contains(json_encode($links), 'secret'), 'External references reject credentials and local targets');
$disabled = configuration(); $disabled['enable'] = false;
check((new Catalogue($disabled))->record(100) === null, 'Disabled plugin disseminates no records');

fixture();
$translation = array_replace(configuration(), ['media_base_url' => 'https://backend.example.org',
	'media_source_url_prefix' => 'https://backend.example.org/media/collection',
	'media_public_url_prefix' => 'https://catalogue.example.org/media/public', 'allowed_media_hosts' => ['catalogue.example.org']]);
SyntheticModel::$records['ca_object_representations'][200]['media_urls'] = [
	'original' => 'https://backend.example.org/media/collection/hash/public%20image.tif',
	'thumbnail' => 'https://backend.example.org/media/collection/hash/thumb.jpg'];
$mapped = (new Catalogue($translation))->record(100);
check($mapped['media'][0]['url'] === 'https://catalogue.example.org/media/public/hash/public%20image.tif', 'Media translation changes the exact source origin and path while preserving encoded filenames');
check($mapped['preview_urls'] === ['https://catalogue.example.org/media/public/hash/thumb.jpg'], 'Native previews receive the same public media path translation');
check(!str_contains(json_encode($mapped), 'backend.example.org'), 'Backend media origin need not be allowed or appear in a translated public record');
require_once __DIR__.'/../lib/Metadata.php';
foreach (['mods', 'oai_dc'] as $format) {
	$tree = json_encode(\TADL\PublicOai\Metadata::render($mapped, $format), JSON_UNESCAPED_SLASHES);
	check(str_contains($tree, 'https://catalogue.example.org/media/public/hash/public%20image.tif') && !str_contains($tree, 'backend.example.org'), 'Translated file links flow through the metadata format: '.$format);
}
foreach (['https://backend.example.org/media/collection-other/file.tif', 'https://backend.example.org/media/collections/file.tif',
	'https://backend.example.org.other.example.org/media/collection/file.tif', 'https://other.example.org/media/collection/file.tif',
	'https://backend.example.org/other/media/collection/file.tif', 'https://backend.example.org/media/Collection/file.tif',
	'https://backend.example.org/media/collection/file.tif?download=1', 'https://backend.example.org/media/collection/file.tif#part',
	'https://user:secret@backend.example.org/media/collection/file.tif', 'https://backend.example.org/media/collection/../private.tif',
	'https://backend.example.org/media/collection/%2e%2e/private.tif', 'https://backend.example.org/media/collection/%252e%252e/private.tif',
	'https://backend.example.org/media/collection/%25252e%25252e/private.tif', 'https://backend.example.org/media/collection/file%2fname.tif',
	'https://backend.example.org/media/collection/file%5cname.tif', 'https://backend.example.org/media/collection/file%0aname.tif',
	'https://backend.example.org/media/collection/file%zzname.tif'] as $url) {
	SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = $url;
	check((new Catalogue($translation))->record(100) === null, 'Translation rejects lookalike origins/paths and unsafe source URLs');
}
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = '/media/collection/hash/public.tif';
check((new Catalogue($translation))->record(100)['media'][0]['url'] === 'https://catalogue.example.org/media/public/hash/public.tif', 'Relative native paths resolve through the backend fallback before public translation');
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = 'https://BACKEND.example.org/media/collection/hash/public.tif';
check((new Catalogue($translation))->record(100)['media'][0]['url'] === 'https://catalogue.example.org/media/public/hash/public.tif', 'Source hostname matching uses DNS case rules');
$unchanged = 'https://catalogue.example.org/media/public/hash/already-public.tif';
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = $unchanged;
check((new Catalogue($translation))->record(100)['media'][0]['url'] === $unchanged, 'Already-public media URLs remain unchanged');
$external = 'https://catalogue.example.org/external/file.tif?source=https://backend.example.org/media/collection/file.tif';
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = $external;
check((new Catalogue($translation))->record(100)['media'][0]['url'] === $external, 'A source URL inside an allowed external query is not translated');
$external = 'https://catalogue.example.org/external/https://backend.example.org/media/collection/file.tif';
SyntheticModel::$records['ca_object_representations'][200]['media_urls']['original'] = $external;
check((new Catalogue($translation))->record(100)['media'][0]['url'] === $external, 'A source URL embedded in an unrelated public pathname is not translated');
SyntheticModel::$records['ca_object_representations'][200]['media_descriptor'] = ['IS_EMBEDDED' => true,
	'INPUT' => ['FETCHED_FROM' => 'https://backend.example.org/media/collection/video', 'MIMETYPE' => 'video/mp4']];
SyntheticModel::$records['ca_object_representations'][200]['media_urls'] = [];
check((new Catalogue($translation))->record(100) === null, 'An embedded source is never translated into a local public file');
$embedded = $translation; $embedded['allowed_media_hosts'][] = 'video.example.org';
$external = 'https://video.example.org/watch?v=synthetic';
SyntheticModel::$records['ca_object_representations'][200]['media_descriptor']['INPUT']['FETCHED_FROM'] = $external;
check((new Catalogue($embedded))->record(100)['media'][0]['url'] === $external, 'An explicitly allowed external embedded URL keeps its query unchanged');

// A stored native blank label is not a representation title. Resolve its public
// filename while keeping manual labels, field permissions and private media intact.
fixture();
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'Public original', 'An explicit representation label wins over an available filename');
foreach (['', '   ', null, [], '[BLANK]', ' [BLANK] '] as $label) {
	SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = $label;
	check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'synthetic-upload.tif', 'An empty or native-placeholder label falls back to the original filename with its extension');
}
SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = ['[BLANK]', 'Real representation title'];
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'Real representation title', 'A placeholder preceding a real preferred label does not trigger filename fallback');
SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = 'A photograph containing [BLANK] in its title';
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'A photograph containing [BLANK] in its title', 'Only an entire placeholder value is treated as a missing label');
SyntheticModel::$blankLabelText = 'No representation label';
foreach (['[No representation label]', '[BLANK]'] as $label) {
	SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = $label;
	check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'synthetic-upload.tif', 'Configured and default native placeholders both use the filename');
}
foreach (['', '   ', '[BLANK]', '[No representation label]', '.', '..'] as $filename) {
	SyntheticModel::$records['ca_object_representations'][200]['original_filename'] = $filename;
	check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === '', 'An unavailable or placeholder filename leaves the representation title empty');
}
unset(SyntheticModel::$records['ca_object_representations'][200]['original_filename']);
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === '', 'A missing original filename does not become a fabricated representation title');
foreach (['/synthetic/staging/frame-front.tif' => 'frame-front.tif',
	'C:\\synthetic\\staging\\frame-back.pdf' => 'frame-back.pdf',
	'\\\\synthetic-server\\staging\\café & snow.png' => 'café & snow.png'] as $filename => $basename) {
	SyntheticModel::$records['ca_object_representations'][200]['original_filename'] = $filename;
	check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === $basename, 'Filename fallback exposes only the basename for Unix and Windows paths, preserving Unicode and extension');
}
ca_users::$denied = ['ca_object_representations.original_filename'];
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === '', 'Anonymous original-filename bundle denial prevents filename fallback');
SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = 'Allowed descriptive title';
check((new Catalogue(configuration()))->record(100)['media'][0]['title'] === 'Allowed descriptive title', 'Denying filename access does not suppress an independently permitted real label');

// Carry resolved titles through the real metadata renderer's multi-file MODS tree.
fixture();
SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = '[BLANK]';
SyntheticModel::$records['ca_object_representations'][200]['original_filename'] = '/synthetic/staging/front & café.tif';
SyntheticModel::$records['ca_object_representations'][201]['original_filename'] = 'SECRET-private-copy.jpg';
SyntheticModel::$records['ca_object_representations'][203] = array_replace(SyntheticModel::$records['ca_object_representations'][200], [
	'preferred_labels.name' => '', 'original_filename' => 'C:\\synthetic\\staging\\source-back.pdf',
	'media_descriptor' => ['original' => ['FILENAME' => 'public-back.pdf'], 'INPUT' => ['MIMETYPE' => 'application/pdf']],
	'media_urls' => ['original' => 'https://media.example.org/media/public-back.pdf']]);
Db::$pdo->exec('INSERT INTO ca_objects_x_object_representations VALUES (8,100,203,0,3)');
function constituentTitles(array $tree): array {
	$titles = [];
	foreach ($tree[0]['children'] as $node) {
		if ($node['element'] !== 'mods:relatedItem'
			|| !array_filter($node['children'], static fn($attribute) => $attribute['element'] === '@type' && $attribute['text'] === 'constituent')) { continue; }
		foreach ($node['children'] as $child) {
			if ($child['element'] !== 'mods:titleInfo') { continue; }
			foreach ($child['children'] as $title) { if ($title['element'] === 'mods:title') { $titles[] = $title['text']; } }
		}
	}
	return $titles;
}
$multiple = (new Catalogue(configuration()))->record(100);
$multipleTree = \TADL\PublicOai\Metadata::render($multiple, 'mods');
check(count($multiple['media']) === 2 && constituentTitles($multipleTree) === ['front & café.tif', 'source-back.pdf'], 'Public multi-file MODS constituents use resolved original filenames as their titles');
check(!str_contains(json_encode($multipleTree), 'SECRET') && !str_contains(json_encode($multipleTree), '[BLANK]'), 'Filename fallback does not introduce private representations or native placeholders into MODS');
ca_users::$denied = ['ca_object_representations.original_filename'];
$withoutFilenames = \TADL\PublicOai\Metadata::render((new Catalogue(configuration()))->record(100), 'mods');
check(constituentTitles($withoutFilenames) === [], 'Multi-file MODS omits titleInfo when neither public labels nor permitted filenames are available');
check(!str_contains(json_encode($withoutFilenames), 'front & caf') && !str_contains(json_encode($withoutFilenames), 'source-back.pdf'), 'Denied original filenames never enter the rendered MODS tree');

// Reproduce the native advanced-ACL regression: loading the intrinsic row works,
// while its implicit metadata search is empty. An explicitly authorized result
// restores descriptive fields without changing the publication audience.
fixture();
SyntheticModel::$records['ca_objects'][100]['type_name'] = 'Photographic print';
$model = Datamodel::getInstanceByTableName('ca_objects');
$model->disableACL(true); $model->load(100); $model->disableACL(false);
check($model->get('ca_objects.idno') === 'EX.001'
	&& $model->get('ca_objects.preferred_labels.name') === null
	&& $model->get('ca_objects.description') === null
	&& $model->get('ca_objects.date') === null && $model->getTypeName() === null,
	'The native boundary models a loaded intrinsic row with ACL-filtered implicit labels and attributes');
SyntheticModel::$implicitMetadataReads = [];
SyntheticModel::$typeNameReads = 0;
$catalogue = new Catalogue(configuration(), $staffRequest);
$restored = $catalogue->record(100);
check($restored['titles'] === ['Example photograph'] && $restored['alternate_titles'] === ['Alternate title']
	&& $restored['description'] === ['Public description.'] && count($restored['dates']) === 2,
	'Explicit approved-row reads restore object labels, descriptions and structured dates');
check($restored['genre'] === ['Photographic print'] && SyntheticModel::$typeNameReads === 0,
	'Type display labels use permitted intrinsic list conversion instead of an ACL-filtered type-vocabulary model');
check($restored['language'] === ['English'] && $restored['rights'] === [['value' => 'Example use statement', 'type' => 'use and reproduction']]
	&& in_array(['type' => 'topic', 'value' => 'Public heading', 'authority' => 'lcsh'], $restored['subjects'], true)
	&& in_array(['type' => 'geographic', 'value' => 'Fictional place'], $restored['subjects'], true)
	&& in_array(['type' => 'topic', 'value' => 'Example subjects'], $restored['subjects'], true),
	'Rights, language, controlled subjects, public places and vocabulary labels survive editor ACL filtering');
$collection = ['type' => 'host', 'title' => 'Example collection',
	'url' => 'https://catalogue.example.org/Detail/collections/500', 'identifier' => 'COLL.001'];
check(in_array($collection, $restored['relations'], true), 'Every public part-of collection contributes its name, identifier and public landing URL');
check(SyntheticModel::$implicitMetadataReads === [], 'The adapter does not use the implicit account-filtered search for descriptive metadata');
check($catalogue->record(100) === $restored && count(SyntheticDescriptiveResult::$created) === count(array_unique(array_map(
	static fn($entry) => $entry[0].'/'.join(',', $entry[1]), SyntheticDescriptiveResult::$created))),
	'Descriptive readers are reused per table and record within one catalogue instance');
foreach ([['ca_object_representations', 201], ['ca_object_representations', 202], ['ca_entities', 301], ['ca_entities', 302]] as [$table, $id]) {
	check(!array_filter(SyntheticDescriptiveResult::$created, static fn($entry) => $entry === [$table, [$id]]),
		'Private, deleted and anonymous-ACL-denied rows are never materialized by the explicit factory: '.$table.'/'.$id);
}
function elementTexts(array $nodes, string $element): array {
	$values = [];
	foreach ($nodes as $node) {
		if ($node['element'] === $element) { $values[] = $node['text']; }
		$values = array_merge($values, elementTexts($node['children'] ?? [], $element));
	}
	return $values;
}
$mods = \TADL\PublicOai\Metadata::render($restored, 'mods');
$hosts = array_values(array_filter($mods[0]['children'], static fn($node) => $node['element'] === 'mods:relatedItem'
	&& in_array(['element' => '@type', 'text' => 'host', 'children' => []], $node['children'], true)));
check(count($hosts) === 1 && elementTexts($hosts, 'mods:title') === ['Example collection']
	&& elementTexts($hosts, 'mods:identifier') === ['COLL.001']
	&& elementTexts($hosts, 'mods:url') === ['https://catalogue.example.org/Detail/collections/500'],
	'MODS host relatedItem contains the approved collection name, identifier and URL');
$dc = \TADL\PublicOai\Metadata::render($restored, 'oai_dc');
$dcRelations = elementTexts($dc, 'dc:relation');
check(!array_diff(['Example collection', 'COLL.001', 'https://catalogue.example.org/Detail/collections/500'], $dcRelations),
	'Dublin Core relations contain the same collection name, identifier and URL');
check(elementTexts($mods, 'mods:abstract') === ['Public description.'] && elementTexts($mods, 'mods:dateCreated') === ['1942']
	&& in_array('Example photograph', elementTexts($mods, 'mods:title'), true)
	&& in_array('Example photograph', elementTexts($dc, 'dc:title'), true)
	&& in_array('Public description.', elementTexts($dc, 'dc:description'), true)
	&& elementTexts($dc, 'dc:date') === ['circa 1940', '1942'],
	'Restored titles, descriptions and dates reach both metadata formats');

foreach (['native', 'public_flags'] as $policy) {
	fixture(); $config = array_replace(configuration(), ['item_acl_policy' => $policy]);
	foreach (['ca_objects', 'ca_object_representations', 'ca_collections'] as $table) {
		Configuration::$typeChecking = true; ca_users::$deniedTypes = [$table.'.1'];
		SyntheticDescriptiveResult::$created = [];
		$denied = (new Catalogue($config))->record(100);
		check($table === 'ca_collections' ? !in_array($collection, $denied['relations'], true) : $denied === null,
			'Anonymous type denial remains effective under '.$policy.': '.$table);
		check(!array_filter(SyntheticDescriptiveResult::$created, static fn($entry) => $entry[0] === $table),
			'Type-denied rows never reach explicit descriptive reads under '.$policy.': '.$table);
		ca_users::$deniedTypes = []; Configuration::$typeChecking = false;
		Configuration::$sourceChecking = true; ca_users::$deniedSources = [$table.'.7'];
		SyntheticDescriptiveResult::$created = [];
		$denied = (new Catalogue($config))->record(100);
		check($table === 'ca_collections' ? !in_array($collection, $denied['relations'], true) : $denied === null,
			'Anonymous source denial remains effective under '.$policy.': '.$table);
		check(!array_filter(SyntheticDescriptiveResult::$created, static fn($entry) => $entry[0] === $table),
			'Source-denied rows never reach explicit descriptive reads under '.$policy.': '.$table);
		ca_users::$deniedSources = []; Configuration::$sourceChecking = false;
	}
	ca_users::$denied = ['ca_objects.preferred_labels', 'ca_objects.description', 'ca_objects.date', 'ca_objects.rights',
		'ca_objects.subjects_text', 'ca_objects.lcsh_terms', 'ca_collections.preferred_labels', 'ca_object_representations.media_caption'];
	SyntheticDescriptiveResult::$reads = [];
	$denied = (new Catalogue($config))->record(100);
	check($denied !== null && $denied['titles'] === [] && $denied['description'] === [] && $denied['dates'] === []
		&& $denied['rights'] === [] && !in_array($collection, $denied['relations'], true) && $denied['media'][0]['caption'] === '',
		'Anonymous metadata bundle denials are retained when explicit result sets restore editor-filtered fields under '.$policy);
	foreach (SyntheticDescriptiveResult::$reads as [$table, $id, $field]) {
		$root = explode('.', substr($field, strlen($table) + 1))[0];
		check(!in_array($table.'.'.$root, ca_users::$denied, true), 'Denied bundles are rejected before descriptive reads: '.$table.'.'.$root);
	}
}

fixture();
$config = array_replace(configuration(), ['item_acl_policy' => 'public_flags']);
Db::$pdo->exec('INSERT INTO ca_acl VALUES (56,200,NULL,NULL,0),(13,500,NULL,NULL,0)');
check((new Catalogue(configuration()))->record(100) === null, 'Native policy still rejects a public representation denied by world ACL');
$GLOBALS['AUTH_CURRENT_USER_ID'] = 99;
$flagged = (new Catalogue($config, $staffRequest))->record(100);
check($flagged['titles'] === ['Example photograph'] && in_array($collection, $flagged['relations'], true)
	&& $flagged['media'][0]['title'] === 'Public original' && $flagged['media'][0]['caption'] === 'Public caption.',
	'Public-flags policy restores all public descriptive paths despite backend representation and collection ACLs');
check((new Catalogue($config))->record(104)['titles'] === ['Example photograph'],
	'Public-flags policy restores descriptive labels on objects whose world ACL denies backend access');
$GLOBALS['AUTH_CURRENT_USER_ID'] = 0;
check((new Catalogue($config, $anonymousRequest))->record(100) === $flagged
	&& $anonymousRequest->user->getPrimaryKey() === 0 && $staffRequest->user->getPrimaryKey() === 99
	&& $GLOBALS['AUTH_CURRENT_USER_ID'] === 0, 'Explicit descriptive reads do not alter users or authentication state');
$GLOBALS['AUTH_CURRENT_USER_ID'] = 99;
SyntheticModel::$records['ca_object_representations'][200]['preferred_labels.name'] = '[BLANK]';
check((new Catalogue($config))->record(100)['media'][0]['title'] === 'synthetic-upload.tif',
	'Filename fallback still works when representation labels are read through explicit result sets');

// Equal numeric IDs across tables and several objects must not share a reader.
fixture();
SyntheticModel::$records['ca_collections'][100] = array_replace(SyntheticModel::$records['ca_collections'][500], ['preferred_labels.name' => 'Same-ID collection', 'idno' => 'COLL.100']);
SyntheticModel::$records['ca_object_representations'][100] = array_replace(SyntheticModel::$records['ca_object_representations'][200], [
	'preferred_labels.name' => 'Same-ID representation', 'media_urls' => ['original' => 'https://media.example.org/media/second.tif', 'thumbnail' => 'https://media.example.org/media/second-thumb.jpg']]);
SyntheticModel::$records['ca_objects'][106] = array_replace(SyntheticModel::$records['ca_objects'][100], ['preferred_labels.name' => ['Second object'], 'description' => ['Second description']]);
SyntheticModel::$records['ca_collections'][501] = array_replace(SyntheticModel::$records['ca_collections'][500], ['preferred_labels.name' => 'Second collection', 'idno' => 'COLL.501']);
Db::$pdo->exec('INSERT INTO ca_objects_x_object_representations VALUES (8,100,100,0,3),(9,106,200,1,0);
	INSERT INTO ca_objects_x_collections VALUES (2,100,100,2,1),(3,106,501,2,0)');
$catalogue = new Catalogue(configuration());
$first = $catalogue->record(100); $second = $catalogue->record(106);
check($first['titles'] === ['Example photograph'] && in_array('Same-ID representation', array_column($first['media'], 'title'), true)
	&& in_array('Same-ID collection', array_column($first['relations'], 'title'), true),
	'Equal object, representation and collection IDs retain table-specific descriptive readers');
check($second['titles'] === ['Second object'] && $second['description'] === ['Second description']
	&& in_array('Second collection', array_column($second['relations'], 'title'), true)
	&& !in_array('Same-ID collection', array_column($second['relations'], 'title'), true),
	'Several objects on one adapter retain record-specific metadata and collection readers');
print 'Public OAI catalogue: '.$checks." checks passed.\n";
