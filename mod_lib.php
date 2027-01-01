<?PHP

// ini helper see  https://www.php.net/manual/en/function.parse-ini-file.php#114842
function parse_ini_file_multi($file, $process_sections = false, $scanner_mode = INI_SCANNER_NORMAL) {
    $explode_str = '.';
    $escape_char = "'";
    // load ini file the normal way
    $data = parse_ini_file($file, $process_sections, $scanner_mode);
    if (!$process_sections) {
        $data = array($data);
    }
    foreach ($data as $section_key => $section) {
        // loop inside the section
        foreach ($section as $key => $value) {
            if (strpos($key, $explode_str)) {
                if (substr($key, 0, 1) !== $escape_char) {
                    // key has a dot. Explode on it, then parse each subkeys
                    // and set value at the right place thanks to references
                    $sub_keys = explode($explode_str, $key);
                    $subs =& $data[$section_key];
                    foreach ($sub_keys as $sub_key) {
                        if (!isset($subs[$sub_key])) {
                            $subs[$sub_key] = [];
                        }
                        $subs =& $subs[$sub_key];
                    }
                    // set the value at the right place
                    $subs = $value;
                    // unset the dotted key, we don't need it anymore
                    unset($data[$section_key][$key]);
                }
                // we have escaped the key, so we keep dots as they are
                else {
                    $new_key = trim($key, $escape_char);
                    $data[$section_key][$new_key] = $value;
                    unset($data[$section_key][$key]);
                }
            }
        }
    }
    if (!$process_sections) {
        $data = $data[0];
    }
    return $data;
}

/**
* Expands %NAME% placeholders in a path with the matching configuration
* constant. Documents use these so they keep working after being copied —
* %PROGRAM_DIR%/pages/login.xml resolves wherever PROGRAM_DIR points.
*
* To make a further constant available to documents, add its name here.
* Constants that are not defined yet are left alone rather than fataling,
* so this is safe to call before the configuration is complete.
*
* @param path : string possibly containing %NAME% placeholders
* @return string
*/

function resolve_path($path)
{
	static $names = ['ROOT_DIR', 'PROGRAM_DIR', 'PLUG_IN_FOLDER'];

	$from = [];
	$to   = [];

	foreach($names as $name)
	{
		if(defined($name))
		{
			$from[] = '%' . $name . '%';
			$to[]   = constant($name);
		}
	}

	return $from ? str_replace($from, $to, $path) : $path;
}

/**
* @param data : simple array with name and value cycling
* @return associative array
*/

function toAssoArray($data)
{
	$result = [];
	
	for($i=1;$i < count($data);$i += 2)
		$result[$data[$i]] = $data[$i + 1];

	return $result;
}

/**
* @param list : Object to generate
* @param data : simple array with name and value cycling
* @param system : boolean filters for system or standard parameter 
*/

function giveArrayArguments($list, $data, $system = false)
{
	$key = (array_values($data) === $data ? toAssoArray($data) : $data);
	return array_filter($key, function ($key) use ($list, $system) { return !$system xor in_array($key, $list); }, ARRAY_FILTER_USE_KEY);
}

/**
* service_create_account
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function getSystemArgument($name, $list, $data)
{
	if(!in_array($name, $list)) throw new Exception( $name .  ' is not a system command');
	$com = giveArrayArguments($list, $data, true);
	//var_dump($name,$com);
	if(array_key_exists($name,$com))
		return $com[$name];
	else
		return false;
}

/**
* service_create_account
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

/**
* Die Intern-Schluessel in eine einheitliche Liste bringen.
*
* Zwei Schreibweisen leben nebeneinander, und beide muessen tragen:
*   key[] = <hex>                       die alte, flache Form - Name unbekannt, Stufe 0
*   key.<name>.token/.level/.sector     die benannte Form
*
* Ein Schluessel OHNE level bekommt 0. Rechte werden hingeschrieben, nicht
* stillschweigend geerbt - sonst waere ein vergessenes level ein Vollzugang.
*
* Die BENANNTEN stehen vorn. Der Aufrufer nimmt den ersten Treffer, und steht
* derselbe Token in beiden Schreibweisen, ist die benannte die gemeinte - die
* flache traegt keine Stufe. Auf die Reihenfolge in der Datei ist dabei kein
* Verlass: parse_ini_file sammelt key[] nach ['key'][0], die Punktschluessel
* expandiert parse_ini_file_multi erst danach - die flache Zeile steht also im
* Array vorn, auch wenn sie in der Datei hinten steht.
*
* @return array je Eintrag ['name','token','level','sector'], benannte zuerst
*/
function intern_key_list($roh)
{
	$res   = [];
	$flach = [];

	if(!is_array($roh)) $roh = [$roh];

	foreach($roh as $name => $eintrag)
	{
		if(is_array($eintrag))
		{
			$token = trim((string) ($eintrag['token'] ?? ''));

			if('' === $token) continue;

			$res[] = ['name'   => (string) $name,
			          'token'  => $token,
			          'level'  => intval($eintrag['level'] ?? 0),
			          'sector' => trim((string) ($eintrag['sector'] ?? ''), '; ')];

			continue;
		}

		$token = trim((string) $eintrag);

		if('' === $token) continue;

		$flach[] = ['name' => is_string($name) ? $name : 'unbenannt',
		            'token' => $token, 'level' => 0, 'sector' => ''];
	}

	return array_merge($res, $flach);
}

/**
* str_replace ueber beliebig tief verschachtelte Werte. Nicht-Zeichenketten
* bleiben unangetastet.
*/
function replace_deep($from, $to, $subject)
{
	if(is_array($subject))
	{
		foreach($subject as $k => $v)
			$subject[$k] = replace_deep($from, $to, $v);

		return $subject;
	}

	return is_string($subject) ? str_replace($from, $to, $subject) : $subject;
}

function createConfigFromINIFile($ini, $list, &$pre, $project = false)
{
	$failed = [];
	
	foreach ($list as $key => $value)
	{
		
		if(defined($key))continue;
		
		if(!array_key_exists($value[0],$ini))
		{
			array_push($failed, $value[0] .  ' does not exist');
			//throw new Exception( $value[0] .  ' does not exist');
			continue;
			//throw new Exception( $value[0] .  ' does not exist');
		}
		
	if($project === false)
		{
			//if(!array_key_exists($value[1],$ini[$value[0]])) throw new Exception( $value[1] .  ' does not exist');
			if(!array_key_exists($value[1],$ini[$value[0]]))
			{
			array_push($failed, $value[1] .  ' does not exist');
			continue;
			//throw new Exception( $value[0] .  ' does not exist');
			}
		
			/* ⚠ str_replace geht nur EINE Ebene tief: bei einem verschachtelten Wert
			*  wird das innere Array zur Zeichenkette 'Array' — mit einer Warnung, sonst
			*  still. parse_ini_file_multi baut die Verschachtelung (key.name.feld) also
			*  auf, und hier wurde sie wieder plattgemacht. Heute traf es nichts, weil
			*  kein verschachtelter Wert in der Konstantentabelle stand; ab dem ersten
			*  waere er lautlos weg gewesen. */
			$ini_value = replace_deep($pre['from'], $pre['to'], $ini[$value[0]][$value[1]]);
			define($key, $ini_value);
			if(!is_array($ini_value)) { array_push($pre['from'], '__' . $key); array_push($pre['to'], $ini_value); }


		}
		
	else

		{
			
			if(!array_key_exists($project,$ini[$value[0]]))
			{
			array_push($failed, $value[1] . '.' . $project .  ' does not exist');
			continue;

			}
			
			if(!array_key_exists($value[1],$ini[$value[0]][$project]))
			{
			array_push($failed, $value[1] .  ' does not exist');
			continue;

			}
		

			$ini_value = str_replace($pre['from'], $pre['to'], $ini[$value[0]][$project][$value[1]]);
			define($key, $ini_value);
			if(!is_array($ini_value)) { array_push($pre['from'], '__' . $key); array_push($pre['to'], $ini_value); }


		}
	}
	
	return $failed;
}

/**
* service_create_account
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function service_create_account( &$system , $user , $keyword , $forename , $surname, $url, $altUrl)
{

//extract db and xmlobject
$db = $system->getSQLObj();
$xml = $system->getXMLObj();


//$xml->child_node(1);
//$xml->child_node(1);
//echo $xml->show_cur_data(0) . ' ';

//echo $xml->save_stream();
//convert to MD5 Hash	
$decode_key = md5($keyword);

/* ⚠ EIN NAME IST VERGEBEN, egal mit welchem Kennwort (2026-10-07). Die Pruefung verglich
*  Name UND Kennwort - derselbe Name mit anderem Kennwort legte ein ZWEITES Konto an
*  (gemessen: claude_agent stand danach zweimal da). Beim Anmelden gewinnt, wessen
*  Kennwort passt, und tbl_user_to_group haengt an der ID: die Gruppen des einen waren fuer
*  den anderen unsichtbar. STW: "Es gab da eh kein Abweisen." Jetzt wird abgewiesen - still
*  nach aussen (zurueck auf URLalt, wie bei jedem Fehlschlag), mit einer Zeile im Log.
*  Vorher gemessen: keine doppelten Namen im Bestand, lokal wie auf orga. */
$db->SQL('SELECT `ID`  FROM `tbl_user_management` WHERE `User` = "' . $db->escape($user) . '" ;');

if(is_Null($tmp = $altUrl))$tmp = "";

if($db->sEffectNum() <> 0)
{
	global $logger_class;
	if(is_object($logger_class))
		$logger_class->setAssert('CREATE_ACCOUNT abgewiesen: der Name "' . $user . '" ist vergeben', 0);
}
else
{




/*
SELECT * FROM (`tbl_user_management` LEFT JOIN `tbl_user_to_group` ON `tbl_user_management`.id=`tbl_user_to_group`.user_id ) LEFT JOIN `tbl_group_management` ON `tbl_user_to_group`.group_id=`tbl_group_management`.id ;
*/


//writes userdata to database
	$entry = 'INSERT INTO `tbl_user_management` (
`ID` ,
`User` ,
`Key` ,
`forename` ,
`surname`,
`securityclass`
)
VALUES (
NULL , \'' . $db->escape($user) . '\', \'' . $decode_key . '\', \'' . $db->escape($forename) . '\', \'' . $db->escape($surname) . '\', 1
);';

$db->SQL($entry);

//fetchs id of the standard group
//$db->SQL('SELECT `ID` FROM `tbl_group_management` WHERE `groupname` = "stdUser" ;');
//$group_id = $db->sResult(0,'ID');

//fetchs userid
//$db->SQL('SELECT `ID` FROM `tbl_user_management` WHERE (`User` = "' . $user . '" AND `Key` = "' . $decode_key . '" ) ORDER BY `ID` DESC LIMIT 0 , 5 ;');


//$user_id = $db->sResult(0,'ID');


//saves user group combination
/*
$entry = 'INSERT INTO `tbl_user_to_group` (
`user_id` ,
`group_id` 
)
VALUES (
' . $user_id . ', ' . $group_id . '
);';
$db->SQL($entry);
   */                            
if(is_Null($tmp = $url))$tmp = "";
}

                                if($_SESSION['@_mod']=='edit')
				$system->setXMLstructur(EDIT_INDEX);     // wie index.php - nicht fest template/edit.xml (2026-10-07)
                                else
				$system->setXMLstructur(FRONTEND_INDEX); // wie index.php - nicht fest template/xml.xml (2026-10-07)
				
				$system->setboolPanel(true);
                                $system->setControlElement("div",  array('id'=>"bars"));

                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
				{
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) {


							print($data);

						}
						return false;
						
					
					
				}
 
                                print($system->getoutput(SEND_HEADER)); //,'utf8'
}

/**
* service_createCode
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function service_createCode(&$system, $groups, $slevel, $url)
{

	//INSERT newtable (user,age,os) SELECT tbl_group_management.ID,table1.age,table2.os FROM tbl_group_management  WHERE table1.user=table2.user;

//extract db and xmlobject
$db = $system->getSQLObj();
$xml = $system->getXMLObj();

    /* ⚠ Hier standen drei Fehler beieinander, und der dritte hielt die Tuer zu:
    *
    *   1. "=" statt ".=" - die Schleife lief 20-mal und ueberschrieb sich selbst, uebrig
    *      blieb EIN Zeichen. Dass $randstring vorher auf '' steht, sagt, dass angehaengt
    *      werden sollte; gewollt waren 20. Das Einloeseformular
    *      (controlfiles/surface_create_code_for_groups.xml) hat am CODE-Feld seit jeher
    *      maxlength="20", und varchar(20) passt genau. Es waren immer 20.
    *   2. rand(0, strlen(...)) greift EINEN Schritt uebers Ende - $characters[62] auf
    *      62 Zeichen ist unter PHP 8 eine Warnung und eine leere Zeichenkette.
    *   3. Alles ging OHNE Anfuehrungszeichen ins INSERT. Gemessen: "Unknown column 'o'
    *      in 'VALUES'" - die Anweisung schlug IMMER fehl. Genau das hat verhindert, dass
    *      dieser ungeschuetzte Endpunkt je funktioniert hat. Das Tor davor
    *      (index.php, modus CREATE_NEW_CODE, Stufe 10) ist die Bedingung dafuer, dass man
    *      das hier ueberhaupt reparieren darf.
    *
    * random_int statt rand: das hier ist ein Zugangscode, der Gruppen vergibt. */
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $randstring = '';
    for ($i = 0; $i < 20; $i++) {
        $randstring .= $characters[random_int(0, strlen($characters) - 1)];
    }

	/* ⚠ Die vergebene Stufe reicht hoechstens bis zur EIGENEN - dieselbe Klammer wie
	*  pushClearance: wer 6 hat, vergibt hoechstens 6. Sonst waere ein Code der Weg, sich
	*  selbst hochzustufen.
	*
	*  ⚠ seclevel wird geschrieben, aber von NIEMANDEM gelesen: service_applyCode holt
	*  nur groups und to_person, und die Stufe kommt allein aus tbl_user_management
	*  beim Anmelden (mod_lib.php:1505). Die Spalte steht im ganzen Code genau einmal -
	*  hier. STW 2026-09-13: "Frueher konnte man anderen Zugriff unter seiner eigenen
	*  Stufe geben" - die Absicht steht im Schema, die lesende Haelfte wurde nie gebaut.
	*  Der Wert bleibt trotzdem korrekt, damit die Absicht sichtbar bleibt. */
	$meine_stufe = is_object($system) ? $system->clearance() : 0;
	$stufe       = max(0, min(intval($slevel), $meine_stufe));

	$entry = "INSERT INTO `tbl_marked_for_group` (
`code` ,
`groups` ,
`seclevel`
)
VALUES (
 '" . $db->escape($randstring) . "', '" . $db->escape($groups) . "' , " . $stufe . "
);";

$_SESSION['http://www.auster-gmbh.de/surface#groupcode'] = $randstring;

$db->SQL($entry);


                               if($_SESSION['@_mod']=='edit')
				$system->setXMLstructur(EDIT_INDEX);     // wie index.php - nicht fest template/edit.xml (2026-10-07)
                                else
				$system->setXMLstructur(FRONTEND_INDEX); // wie index.php - nicht fest template/xml.xml (2026-10-07)
				
				$system->setboolPanel(true);
                                $system->setControlElement("div",  array('id'=>"bars"));

                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
				{
					unset($_SESSION['http://www.auster-gmbh.de/surface#groupcode'] );
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) {


							print($data);

						}
						
						return false;
						
					
					
				}
 
                                print($system->getoutput(SEND_HEADER));

}

/**
* service_createCode
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function service_applyCode(&$system, $code, $url)
{
global $_SESSION;
	//INSERT newtable (user,age,os) SELECT tbl_group_management.ID,table1.age,table2.os FROM tbl_group_management  WHERE table1.user=table2.user;
	
//extract db and xmlobject
$db = $system->getSQLObj();
$xml = $system->getXMLObj();

if(!($id = $_SESSION['http://www.auster-gmbh.de/surface#id']))return false;


$db->SQL('SELECT tbl_marked_for_group.groups, tbl_marked_for_group.to_person FROM tbl_marked_for_group WHERE `code` = "' . $db->escape($code) . '" ;');

if(($max = $db->sEffectNum()) == 0)return false;


$groups_str = $db->sResult(0,'tbl_marked_for_group.groups');
$to_person = $db->sResult(0,'tbl_marked_for_group.to_person');
$groups = explode(';', $groups_str);


foreach ($groups as $group) {

	
	$db->SQL("INSERT INTO tbl_user_to_group (user_id, group_id) SELECT  $id,  tbl_group_management.ID FROM tbl_group_management WHERE groupname = '$group';");
	
}
 	
if($to_person)$db->SQL("INSERT INTO tbl_user_to_person (user_id, person_id) VALUES ($id, $to_person);"); 

$db->SQL('DELETE FROM tbl_marked_for_group WHERE `code` = "' . $db->escape($code) . '" ;');




                               if($_SESSION['@_mod']=='edit')
				$system->setXMLstructur(EDIT_INDEX);     // wie index.php - nicht fest template/edit.xml (2026-10-07)
                                else
				$system->setXMLstructur(FRONTEND_INDEX); // wie index.php - nicht fest template/xml.xml (2026-10-07)
				
				$system->setboolPanel(true);
                                $system->setControlElement("div",  array('id'=>"bars"));

                                $system->setTreeNodeName($url);
                                if(!$system->generate())
				{
					unset($_SESSION['http://www.auster-gmbh.de/surface#groupcode'] );
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) {


							print($data);

						}
						
						return false;
						
					
					
				}
 
                                print($system->getoutput(SEND_HEADER));

}

/**
* service_log_in
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function service_log_in( &$system , $user , $key)
{
	                        
				global $_SESSION;
				global $_REQUEST;
                               
                                $unlocked = login($system, $user, $key);
                                

                                if($_SESSION['@_mod']=='edit')
				$system->setXMLstructur(EDIT_INDEX);     // wie index.php - nicht fest template/edit.xml (2026-10-07)
                                else
				$system->setXMLstructur(FRONTEND_INDEX); // wie index.php - nicht fest template/xml.xml (2026-10-07)
				

                               if($unlocked && is_Null($tmp = $_REQUEST['URL']))$tmp = "";
                               if(!$unlocked && is_Null($tmp = $_REQUEST['URLalt']))$tmp = "";

                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
				{
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) {


							print($data);

						}
						return false;
						
					
					
				}
 
                                print($system->getoutput(SEND_HEADER));
}

function service_log_out( &$system)
{
	                        
				global $_SESSION;
				global $_REQUEST;
                               
                                
                                
                                
                                
                                
                               logout($system, $user, $key);
                                

                                if($_SESSION['@_mod']=='edit')
				$system->setXMLstructur(EDIT_INDEX);     // wie index.php - nicht fest template/edit.xml (2026-10-07)
                                else
				$system->setXMLstructur(FRONTEND_INDEX); // wie index.php - nicht fest template/xml.xml (2026-10-07)
				
				$system->setboolPanel(true);
                                $system->setControlElement("div",  array('id'=>"bars"));

                                $system->setTreeNodeName('');
                               if(is_Null($tmp = $_REQUEST['URL']))$tmp = "";
                               
                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
				{
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) {


							print($data);

						}
						return false;
						
					
					
				}
 
                                print($system->getoutput(SEND_HEADER));
}

/**
* service_view_doc
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/

function service_view_doc( &$system , $URL )
{
	//echo 'hallo ' . $URL;
	//extract db and xmlobject
$db = $system->getSQLObj();
$xml = $system->getXMLObj();

	$xml->setNewTree('http://www.auster-gmbh.de/system');
	$xml->set_definition_context('TYPE','XML');
	$xml->set_definition_context('MIME','<?xml version="1.0" encoding="UTF-8"?>');
	$xml->set_definition_context('DOC','');
	
		$namespace = array();
		$namespace['xmlns'] = 'http://www.auster-gmbh.de/system';
		$namespace['xmlns:owl'] = 'http://www.w3.org/2002/07/owl';
		$namespace['xmlns:rdf'] = 'http://www.w3.org/1999/02/22-rdf-syntax-ns';
		$namespace['xmlns:rdfs'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:xsd'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:pedl'] = 'http://www.w3.org/2006/05/pedl-lib';
		$namespace['xmlns:ate'] = 'http://www.auster-gmbh.de/2010/08/anttree-lib';
		
		//echo get_Class($xml);
	
		
		$xml->createTree('http://qportal-project.org/regsys','rdf:RDF', $namespace);
		
				$xml->set_first_node();
		$stamp = $xml->position_stamp();
		
		$tmpstamp = $stamp;
		
		$xml->use_ns_def_strict(true);
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system');
		$xml->tag_open($this, "owl:Ontology", $attrib);
		$xml->tag_close($this, "owl:Ontology");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#SystemUser');
		$xml->tag_open($this, "rdfs:Class", $attrib);
				
				$attrib = array('rdf:resource' => 'http://www.w3.org/2000/01/rdf-schema#Class');
				$xml->tag_open($this, "rdfs:subClassOf", $attrib);
				$xml->tag_close($this, "rdfs:subClassOf");
				


		$xml->tag_close($this, "rdfs:Class");

		$xml->use_ns_def_strict(false);
		
		print($xml->save_Stream('UTF-8',true));
}

/**
* service_call_ontology_tagstructur
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
*/
function  service_call_ontology_tagstructur( &$system , $URI )
{
$db = $system->getSQLObj();
$xml = $system->getXMLObj();

	$xml->setNewTree('http://www.auster-gmbh.de/system');
	$xml->set_definition_context('TYPE','XML');
	$xml->set_definition_context('MIME','<?xml version="1.0" encoding="UTF-8"?>');
	$xml->set_definition_context('DOC','');
	
		$namespace = array();
		$namespace['xmlns'] = 'http://www.auster-gmbh.de/system';
		$namespace['xmlns:owl'] = 'http://www.w3.org/2002/07/owl';
		$namespace['xmlns:rdf'] = 'http://www.w3.org/1999/02/22-rdf-syntax-ns';
		$namespace['xmlns:rdfs'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:xsd'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:pedl'] = 'http://www.w3.org/2006/05/pedl-lib';
		
		//echo get_Class($xml);
	
		
		$xml->createTree('http://qportal-project.org/regsys','rdf:RDF', $namespace);
		
				$xml->set_first_node();
		$stamp = $xml->position_stamp();
		
		$tmpstamp = $stamp;
		
		$xml->use_ns_def_strict(true);
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system');
		$xml->tag_open($this, "owl:Ontology", $attrib);
		$xml->tag_close($this, "owl:Ontology");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#SystemUser');
		$xml->tag_open($this, "rdfs:Class", $attrib);
				
				$attrib = array('rdf:resource' => 'http://www.w3.org/2000/01/rdf-schema#Class');
				$xml->tag_open($this, "rdfs:subClassOf", $attrib);
				$xml->tag_close($this, "rdfs:subClassOf");
				
		$xml->tag_close($this, "rdfs:Class");

		$xml->use_ns_def_strict(false);
		
		print($xml->save_Stream('UTF-8',true));
}


/**
* DARF DER AUFRUFER DIESEN NAMENSRAUM LESEN / AENDERN? (STW 2026-12-31)
*
* Namensraeume stehen global zur Verfuegung. Eingeschraenkt ist nur, wozu es in
* tbl_surface_doc_access eine Zeile gibt - ohne Zeile ist das Lesen frei. Das AENDERN
* ist ohne Zeile nicht frei, sondern verlangt Stufe 10 (wie __save_back).
*
* Mehrere Zeilen je Dokument sind Alternativen, EINE passende genuegt: "Sektor alpha ab
* Stufe 10, Sektor beta ab Stufe 6" sind zwei Zeilen. Leerer Sektor = jeder Sektor.
*
* Die Regel steht in der Datenbank und nicht am owl:Ontology: wer das Dokument aendern
* darf, verschoebe sonst seine eigene Grenze.
*
* @param $doc_id : tbl_surface_doc_overview.id
* @param $write : false = lesen, true = aendern
*/
function qp_namespace_allowed(&$system, $doc_id, $write = false)
{
	global $logger_class;

	$db = $system->getSQLObj();
	$level = $system->clearance();

	$db->SQL('CREATE TABLE IF NOT EXISTS tbl_surface_doc_access ('
		. ' id INT NOT NULL AUTO_INCREMENT,'
		. ' int_doc_id INT NOT NULL,'
		. ' int_read_level INT NOT NULL DEFAULT 0,'
		. ' int_write_level INT NOT NULL DEFAULT 10,'
		. ' txt_sector VARCHAR(100) NOT NULL DEFAULT \'\','
		. ' PRIMARY KEY (id),'
		. ' UNIQUE KEY doc_sector (int_doc_id, txt_sector) )');

	$rst = $db->get_rst('SELECT * FROM tbl_surface_doc_access WHERE int_doc_id = ' . intval($doc_id) . ';');

	// eine gescheiterte Abfrage sieht aus wie "keine Zeile" - und das hiesse frei
	if($db->errno() <> 0)
	{
		$logger_class->setAssert('Namensraum ' . intval($doc_id) . ': Zugriffstabelle nicht lesbar, abgewiesen', 0);
		return false;
	}

	$allowed = false;

	if(!$rst->first_ds())
		$allowed = !$write || $level >= 10;
	else
	{
		$sectors = array_map('trim', explode(';', $system->sectors()));

		for(; !$rst->EOF() && !$allowed; $rst->next_ds())
		{
			$sector = trim((string) $rst->value('tbl_surface_doc_access.txt_sector'));
			$need = intval($rst->value('tbl_surface_doc_access.' . ($write ? 'int_write_level' : 'int_read_level')));

			$allowed = ($sector === '' || in_array($sector, $sectors, true)) && $level >= $need;
		}
	}

	// nach aussen sieht eine Absage aus wie "gibt es nicht", nur das Log weiss es
	if(!$allowed)
		$logger_class->setAssert('Namensraum ' . intval($doc_id) . ($write ? ' aendern' : ' lesen')
			. ' abgewiesen: Aufrufer hat Stufe ' . $level, 0);

	return $allowed;
}

/**
* service_call_ontology_list
* ----------------------------------------------------
* Das Verzeichnis der Namensraeume als JSON: [{"uri":..,"label":..,"comment":..}, ...]
* Gegenstueck zu modus=ONTOLOGY (2027-01-01): genannt wird genau das, was der Aufrufer
* dort auch bekaeme - was er nicht lesen darf und was keine Datei hat, fehlt ohne Hinweis.
* Der Dateiort bleibt drin.
*
* @param system : ContentGenerator
*/
function service_call_ontology_list( &$system )
{
	global $logger_class;

	$db = $system->getSQLObj();
	$rst = $db->get_rst('SELECT * FROM tbl_surface_doc_overview ORDER BY txt_doc_URI;');

	header('Content-Type: application/json; charset=UTF-8');

	// eine gescheiterte Abfrage darf nicht wie ein leeres Verzeichnis aussehen
	if($db->errno() <> 0)
	{
		$logger_class->setAssert('ONTOLOGY_LIST: Verzeichnis nicht lesbar', 0);
		http_response_code(500);
		print('[]');
		return false;
	}

	$list = array();

	if($rst->first_ds())
		for(; !$rst->EOF(); $rst->next_ds())
		{
			if(!is_file((string) $rst->value('tbl_surface_doc_overview.txt_doc_URL'))) continue;
			if(!qp_namespace_allowed($system, $rst->value('tbl_surface_doc_overview.id'))) continue;

			$list[] = array(
				'uri' => (string) $rst->value('tbl_surface_doc_overview.txt_doc_URI'),
				'label' => trim((string) $rst->value('tbl_surface_doc_overview.txt_doc_label')),
				'comment' => trim((string) $rst->value('tbl_surface_doc_overview.txt_doc_comment')));
		}

	print(json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	return true;
}

/**
* service_call_ontology
* ----------------------------------------------------
* @param engine : Object to generate
* @param URL : spezific URL to load
* Verwendung nicht gesichert
*/

function service_call_ontology( &$system , $URI )
{
	global $logger_class;

$db = $system->getSQLObj();
$xml = $system->getXMLObj();

$query = "SELECT * FROM tbl_surface_doc_overview WHERE tbl_surface_doc_overview.txt_doc_URI = '" . $URI . "';";

$rst = $db->get_rst($query);

$rst->first_ds();

if($rst->rst_num() > 0 && qp_namespace_allowed($system, $rst->value('tbl_surface_doc_overview.id')))
{

	if(is_file( $rst->value('tbl_surface_doc_overview.txt_doc_URL')))
	{

				$logger_class->setAssert($rst->value('tbl_surface_doc_overview.txt_doc_URL') ." was found", 0) ;

				$system->setXMLstructur($rst->value('tbl_surface_doc_overview.txt_doc_URL'));
				
				$system->setboolPanel(false);

                if(is_Null($tmp = $_REQUEST['r']))$tmp = "";
                               // var_dump($tmp, $rst->value('tbl_surface_doc_overview.txt_doc_URL'));
                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
                                {
					http_response_code(404);
					$logger_class->setAssert('ONTOLOGY generate() failed for URI="' . $URI . '" file="' . $rst->value('tbl_surface_doc_overview.txt_doc_URL') . '"', 0);
						if (!($fp = fopen('./error/404.html', "r"))) {

							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096))
						{


							print($data);

						}
						return false;

				}

 				$xmlobj = $system->getXMLObj();

 				$xmlobj->set_special('modus', 'trace');

                print($system->getoutput(SEND_HEADER,'UTF-8')); //ISO 8859-1

	//$xml->load( $rst->value('tbl_surface_doc_overview.txt_doc_URL'),0);
		//	$xml->use_ns_def_strict(false);
		
	//print($xml->save_Stream('UTF-8',true));
	}
	else
	{
		$missing_url = $rst->value('tbl_surface_doc_overview.txt_doc_URL');
		$logger_class->setAssert('ONTOLOGY file not found on disk: "' . $missing_url . '" (URI="' . $URI . '")', 0);
		http_response_code(404);
		if ($fp = fopen('./error/404.html', 'r')) { while ($data = fread($fp, 4096)) print($data); fclose($fp); }
		else print('404 Not Found');
		return false;
	}
}
else
{
	$logger_class->setAssert('ONTOLOGY URI not found in database: "' . $URI . '"', 0);
	http_response_code(404);
	if ($fp = fopen('./error/404.html', 'r')) { while ($data = fread($fp, 4096)) print($data); fclose($fp); }
	else print('404 Not Found');
	return false;
}
//echo $query . " " . $rst->value('tbl_surface_doc_overview.txt_doc_URL') . " " . $rst->rst_num();

/*

	$xml->setNewTree('http://www.auster-gmbh.de/system');
	$xml->set_definition_context('TYPE','XML');
	$xml->set_definition_context('MIME','<?xml version="1.0" encoding="UTF-8"?>');
	$xml->set_definition_context('DOC','');
	
		$namespace = array();
		$namespace['xmlns'] = 'http://www.auster-gmbh.de/system';
		$namespace['xmlns:owl'] = 'http://www.w3.org/2002/07/owl';
		$namespace['xmlns:rdf'] = 'http://www.w3.org/1999/02/22-rdf-syntax-ns';
		$namespace['xmlns:rdfs'] = 'http://www.w3.org/2000/01/rdf-schema';
		//$namespace['xmlns:xsd'] = 'http://www.w3.org/2000/01/rdf-schema';
		//$namespace['xmlns:pedl'] = 'http://www.w3.org/2006/05/pedl-lib';
		$namespace['xmlns:ate'] = 'http://www.auster-gmbh.de/2010/08/anttree-lib';
		$namespace['xmlns:svg'] = 'http://www.w3.org/2000/svg';
		$namespace['xmlns:xlink'] = 'http://www.w3.org/1999/xlink';
		
		//echo get_Class($xml);
	
		
		$xml->createTree('http://qportal-project.org/regsys','rdf:RDF', $namespace);
		
				$xml->set_first_node();
		$stamp = $xml->position_stamp();
		
		$tmpstamp = $stamp;
		
		$xml->use_ns_def_strict(true);
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system');
		$xml->tag_open($this, "owl:Ontology", $attrib);
		
			$attrib = array();
			$xml->tag_open($this, "rdfs:label", $attrib);
			$name = 'System';
			$xml->cdata_ref($this,$name);
			$xml->tag_close($this, "rdfs:label");
			

			$attrib = array( 'rdf:resource' => 'http://www.auster-gmbh.de/2010/08/anttree-lib' );
			$xml->tag_open($this, "owl:imports", $attrib);
			$xml->tag_close($this, "owl:imports");

			//http://www.auster-gmbh.de/2010/08/anttree-lib
		
		$xml->tag_close($this, "owl:Ontology");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#SystemUser');
		$xml->tag_open($this, "rdfs:Class", $attrib);
				
			$attrib = array();
			$xml->tag_open($this, "rdfs:label", $attrib);
			$name = 'SystemUser';
			$xml->cdata_ref($this,$name);
			$xml->tag_close($this, "rdfs:label");
				
			$attrib = array('rdf:resource' => 'http://www.w3.org/2000/01/rdf-schema#Class');
			$xml->tag_open($this, "rdfs:subClassOf", $attrib);
			$xml->tag_close($this, "rdfs:subClassOf");
			
			$attrib = array();
			$xml->tag_open($this, "ate:isDisplayed2DImage", $attrib);
					
				$attrib = array('svg:width'=>'20','svg:height'=>'20','xlink:href'=>'img/user.png');					
				$xml->tag_open($this, "svg:image", $attrib);
				$xml->tag_close($this, "svg:image");

			$xml->tag_close($this, "ate:isDisplayed2DImage");
				
		$xml->tag_close($this, "rdfs:Class");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#SystemGroup');
		$xml->tag_open($this, "rdfs:Class", $attrib);
				
				$attrib = array();
				$xml->tag_open($this, "rdfs:label", $attrib);
				$name = 'SystemGroup';
				$xml->cdata_ref($this,$name);
				$xml->tag_close($this, "rdfs:label");
				
				$attrib = array('rdf:resource' => 'http://www.w3.org/2000/01/rdf-schema#Class');
				$xml->tag_open($this, "rdfs:subClassOf", $attrib);
				$xml->tag_close($this, "rdfs:subClassOf");
				
				$attrib = array();
				$xml->tag_open($this, "ate:isDisplayed2DImage", $attrib);
					
				$attrib = array('svg:width'=>'20','svg:height'=>'20','xlink:href'=>'img/group.png');					
				$xml->tag_open($this, "svg:image", $attrib);
				$xml->tag_close($this, "svg:image");

			$xml->tag_close($this, "ate:isDisplayed2DImage");
				
				
		$xml->tag_close($this, "rdfs:Class");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#Surname');
		$xml->tag_open($this, "rdfs:Literal", $attrib);
				
				$attrib = array();
				$xml->tag_open($this, "rdfs:label", $attrib);
				$name = 'Surname';
				$xml->cdata_ref($this,$name);
				$xml->tag_close($this, "rdfs:label");
				
				
		$xml->tag_close($this, "rdfs:Literal");
		
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#Forename');
		$xml->tag_open($this, "rdfs:Literal", $attrib);
				
				$attrib = array();
				$xml->tag_open($this, "rdfs:label", $attrib);
				$name = 'Forename';
				$xml->cdata_ref($this,$name);
				$xml->tag_close($this, "rdfs:label");
				
				
		$xml->tag_close($this, "rdfs:Literal");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#hasSurname');
		$xml->tag_open($this, "rdf:Property", $attrib);
					$attrib = array();
			$xml->tag_open($this, "rdfs:label", $attrib);
			$name = 'hasSurname';
			$xml->cdata_ref($this,$name);
			$xml->tag_close($this, "rdfs:label");
				
			$attrib = array('rdf:resource' => 'http://www.auster-gmbh.de/system#SystemUser');
			$xml->tag_open($this, "rdfs:domain", $attrib);
			$xml->tag_close($this, "rdfs:domain");

			$attrib = array('rdf:resource' => 'http://www.auster-gmbh.de/system#Surname');
			$xml->tag_open($this, "rdfs:range", $attrib);
			$xml->tag_close($this, "rdfs:range");
			
			$attrib = array('rdf:resource' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#Property');
			$xml->tag_open($this, "rdfs:subPropertyOf", $attrib);
			$xml->tag_close($this, "rdfs:subPropertyOf");
			
		$xml->tag_close($this, "rdf:Property");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#hasForename');
		$xml->tag_open($this, "rdf:Property", $attrib);
					$attrib = array();
			$xml->tag_open($this, "rdfs:label", $attrib);
			$name = 'hasForename';
			$xml->cdata_ref($this,$name);
			$xml->tag_close($this, "rdfs:label");
				
			$attrib = array('rdf:resource' => 'http://www.auster-gmbh.de/system#SystemUser');
			$xml->tag_open($this, "rdfs:domain", $attrib);
			$xml->tag_close($this, "rdfs:domain");

			$attrib = array('rdf:resource' => 'http://www.auster-gmbh.de/system#Forename');
			$xml->tag_open($this, "rdfs:range", $attrib);
			$xml->tag_close($this, "rdfs:range");
			
			$attrib = array('rdf:resource' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#Property');
			$xml->tag_open($this, "rdfs:subPropertyOf", $attrib);
			$xml->tag_close($this, "rdfs:subPropertyOf");
			
		$xml->tag_close($this, "rdf:Property");
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system#SystemUser_' . 
		$_SESSION['http://www.auster-gmbh.de/surface#user']);
		$xml->tag_open($this, "SystemGroup", $attrib);
				
				$attrib = array();
				$xml->tag_open($this, "rdfs:label", $attrib);
				$name = $_SESSION['http://www.auster-gmbh.de/surface#user'];
				$xml->cdata_ref($this,$name);
				$xml->tag_close($this, "rdfs:label");
				
				
		$xml->tag_close($this, "SystemGroup");
*/		
		/*
		$attrib = array('rdf:ID' => 'PhpClass');
		$xml->tag_open($this, "pedl:Object_Class", $attrib);
		$xml->tag_close($this, "pedl:Object_Class");
		
		$attrib = array('rdf:ID' => 'PhpMethod');
		$xml->tag_open($this, "pedl:Object_Function", $attrib);
		$xml->tag_close($this, "pedl:Object_Function");
		
		$attrib = array('rdf:ID' => 'PhpConstructor');
		$xml->tag_open($this, "pedl:Object_Constructor", $attrib);
		$xml->tag_close($this, "pedl:Object_Constructor");
		
		$attrib = array('rdf:ID' => 'PhpParameter');
		$xml->tag_open($this, "pedl:Object_Parameter", $attrib);
		$xml->tag_close($this, "pedl:Object_Parameter");
		
		$attrib = array('rdf:ID' => 'System');
		$xml->tag_open($this, "PhpClass", $attrib);
		$xml->tag_close($this, "PhpClass");
		
		$attrib = array('rdf:ID' => 'Variable');
		$xml->tag_open($this, "PhpParameter", $attrib);
		$xml->tag_close($this, "PhpParameter");
		
		$attrib = array('rdf:ID' => 'System.Parser');
		$xml->tag_open($this, "Variable", $attrib);
		$xml->tag_close($this, "Variable");
		
		$attrib = array('rdf:ID' => 'System.FuncTree');
		$xml->tag_open($this, "Variable", $attrib);
		$xml->tag_close($this, "Variable");
		
		$attrib = array('rdf:ID' => 'System.Content');
		$xml->tag_open($this, "Variable", $attrib);
		$xml->tag_close($this, "Variable");
		
		$attrib = array('rdf:ID' => 'System.CurRef');
		$xml->tag_open($this, "Variable", $attrib);
		$xml->tag_close($this, "Variable");
		
		$attrib = null;
		$xml->tag_open($this, "System", $attrib);
				
				$xml->tag_open($this, "System.Parser", $attrib);
				$xml->cdata_ref($this,$xml);
				$xml->tag_close($this, "System.Parser");
				
				$xml->tag_open($this, "System.FuncTree", $attrib);
				$xml->cdata_ref($this,$this);
				$xml->tag_close($this, "System.FuncTree");
				
				$xml->tag_open($this, "System.Content", $attrib);
				$xml->cdata_ref($this,$system);
				$xml->tag_close($this, "System.Content");
				
				$xml->tag_open($this, "System.CurRef", $attrib);
				$xml->cdata($this,null);
				$xml->tag_close($this, "System.CurRef");
		$xml->tag_close($this, "PhpParameter");
		
		$attrib = array('rdf:ID' => 'Class_Collection');
		$xml->tag_open($this, "owl:Class", $attrib);
		$xml->tag_close($this, "owl:Class");
		
		$attrib = array('rdf:ID' => 'Class_Instance');
		$xml->tag_open($this, "owl:Class", $attrib);
		$xml->tag_close($this, "owl:Class");
		
		
		//$xml->create_Ns_Node("owl:Class");
		//$xml->set_node_attrib('rdf:ID','Class_Collection');
		//$xml->parent_node();
		
		$attrib = array('rdf:about' => '#has_method');
		$xml->tag_open($this, "rdf:Property", $attrib);
		
			$attrib = array('rdf:resource' => '#PhpClass');
			$xml->tag_open($this, "rdfs:domain", $attrib);
			$xml->tag_close($this, "rdfs:domain");

			$attrib = array('rdf:resource' => '#PhpMethod');
			$xml->tag_open($this, "rdfs:range", $attrib);
			$xml->tag_close($this, "rdfs:range");
			
		$xml->tag_close($this, "rdf:Property");
		
		$attrib = array('rdf:about' => '#has_constructor');
		$xml->tag_open($this, "rdf:Property", $attrib);
		
			$attrib = array('rdf:resource' => '#PhpClass');
			$xml->tag_open($this, "rdfs:domain", $attrib);
			$xml->tag_close($this, "rdfs:domain");

			$attrib = array('rdf:resource' => '#PhpConstructor');
			$xml->tag_open($this, "rdfs:range", $attrib);
			$xml->tag_close($this, "rdfs:range");
			
		$xml->tag_close($this, "rdf:Property");

		$attrib = array('rdf:about' => '#has_parameter');
		$xml->tag_open($this, "rdf:Property", $attrib);
		
			$attrib = array('rdf:resource' => '#PhpMethod');
			$xml->tag_open($this, "rdfs:domain", $attrib);
			$xml->tag_close($this, "rdfs:domain");

			$attrib = array('rdf:resource' => '#PhpParameter');
			$xml->tag_open($this, "rdfs:range", $attrib);
			$xml->tag_close($this, "rdfs:range");
			
		$xml->tag_close($this, "rdf:Property");
		
		
		$attrib = null;
		$xml->tag_open($this, "Class_Collection", $attrib);
		
			$xml->tag_open($this, "rdf:Bag", $attrib);
			$xml->tag_close($this, "rdf:Bag");

		$xml->tag_close($this, "Class_Collection");
		
		$xml->tag_open($this, "Class_Instance", $attrib);
		
			$xml->tag_open($this, "rdf:Bag", $attrib);
			$xml->tag_close($this, "rdf:Bag");

		$xml->tag_close($this, "Class_Instance");
		*/
	//	$xml->use_ns_def_strict(false);
		
	//	print($xml->save_Stream('UTF-8',true));
}

function service_create_node_ontology( &$system , $content )
{

//echo "$URI, $stamp, $new_node, $label, $comment";

$db = $system->getSQLObj();
$xml = $system->getXMLObj();

$csv = new xml_semantic();
$csv->load_Stream($content,0,"CSV");

// der CSV_handle liefert je Zelle ein <COLUMN NAME="command">; $input[Spalte][Zeile]
$names = array('command','id','ns','URI','goto','attib','stamp','newstamp','success');
$input = array_fill(0, count($names), array());
$list_of_root_nodes = array();
$catched = array();

if($csv->seek_node('http://www.csv.de/csv#COLUMN'))
	foreach($csv->get_result() as $cell)
		if(false !== $pos = array_search($cell->get_attribute('NAME'), $names, true))
			$input[$pos][] = $cell;

foreach($input as $pos => $column)
	if(count($column) == 0 || count($column) <> count($input[0]))
	{
		echo "Ungueltige CSV Abfrage, " . $names[$pos] . " ist nicht vorhanden.";
		return;
	}

// Spalte 4 (goto) nennt den Vorgaenger: 0 haengt am Stempel, sonst an der id einer Zeile
foreach($input[4] as $row => $cell)
	$list_of_root_nodes[intval($cell->getdata(0))][] = $row;

level_tasklist($list_of_root_nodes,$input,$catched,0, $system , $content );


//$input[0] = &$csv->get_result();
//$point[0] = 
//$csv->flash_result();
//echo $res[0]->getdata(0);

//if($csv->seek_node()){$input[1] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[2] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[3] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[4] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[5] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[6] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[7] = &$csv->get_result();$csv->flash_result();}
//if($csv->seek_node()){$input[8] = &$csv->get_result();$csv->flash_result();}

//echo count($input[6]);
$csv->flash_result();
echo $csv->save_stream();

// Gespeichert wird nur, wenn etwas angelegt wurde: die Schleife schreibt JEDEN geladenen Baum
// zurueck, und ein abgewiesener Aufruf soll keine Datei anfassen.
$created = false;
foreach($input[8] as $cell)
	if('true' === trim((string) $cell->getdata(0))) $created = true;
if(!$created) return;

$j = 0;
do{
$xml->save_file();
}
while($xml->change_idx($j++));
//$csv->save_stream();
//load($this->getdata(),1,$doc_type);
/*
$query = "SELECT * FROM tbl_surface_doc_overview WHERE tbl_surface_doc_overview.txt_doc_URI = '" . $URI . "';";

$rst = $db->get_rst($query);

$rst->first_ds();

if($rst->rst_num() > 0)
{
	
	if(is_file( $rst->value('tbl_surface_doc_overview.txt_doc_URL'))) 
	{

				$system->setXMLstructur($rst->value('tbl_surface_doc_overview.txt_doc_URL'));
				
				$system->setboolPanel(false);
                                
                                if(is_Null($tmp = $_REQUEST['r']))$tmp = "";
                                
                                $system->setTreeNodeName($tmp);
                                if(!$system->generate())
				{
					       
						if (!($fp = fopen('./error/404.html', "r"))) {
                
							print("This page is not supported");
							return false;
						}


						while ($data = fread($fp, 4096)) 
						{


							print($data);

						}
						return false;
						
					
					
				}
 				
 				
 				if($xml->go_to_stamp($stamp))
					$xml->create_Ns_Node($new_node); //
					$hash = $xml->position_hash_pos();
				//echo 
 				//$xmlobj->set_special('modus', 'trace');
 				echo "ns;tag;attrib;onpos;stamp;success\n";
				echo $URI . ';' . $new_node . ';null;' . $stamp . ';' . $hash . ';';                               
                               if($system->saveoutput(SEND_HEADER,'ISO 8859-1'))
                               //$this->XMLlist->save_file($out,$set_header); -->bool
                                echo 'true';
                               else
			        echo 'false';

}
}
*/
 				//echo $content;
}

/**
* helpfunc for service_create_node_ontology
* @param &$levellist : 2D array of indexes in table, sorted by goto value
* @param &$table : 2D array of csv file (not assoc)
* @param $curpos : single int value for current parent-node 
*/
function level_tasklist(&$levellist,&$table,&$catched,$curpos,  &$system , $content )
{

  $csv_param = null;
  
  
  $xml = $system->getXMLObj();
	
  if(isset($levellist[$curpos]) && !in_array($curpos, $catched))
  {
  $catched[] = $curpos;
  $stored = false;
  $pos = 0;
  $false = 'false';

  	for($i = 0; $i < count($levellist[$curpos]); $i++)
  	{
    	$id = intval($table[1][$levellist[$curpos][$i]]->getdata(0));
    
    	
    //TODO Fehlerbehandlung, DAtei nicht gefunden
    //if(!is_object($table[1][$levellist[$curpos][$i]]) )echo "ist kein objekt!\n";
    //if(!isset($table[1][$levellist[$curpos][$i]]) )echo "ist nicht gesetzt!\n";
    	//echo "$curpos -> id= '$id' auf index(" . $levellist[$curpos][$i] . ") \n";
    	// der erste geladene Baum hat den Index 0
    	if(false !== $pos = find_and_load_uri(
    		$system , 
    		$table[2][$levellist[$curpos][$i]]->getdata(0) ))
    	{
    	$stamp = $table[6][$levellist[$curpos][$i]]->getdata(0);
    	$node = $table[3][$levellist[$curpos][$i]]->getdata(0); 

	  /**
	  *  creates a list of attributes for a new node
	  *
	  *
	  */
	  $csv_param = new xml_semantic();
	  // die innere Liste trennt ihre Zeilen mit ~; die Option line_end erreicht den CSV_handle nicht mehr
	  $rows = str_replace('~', "\n", (string) $table[5][$levellist[$curpos][$i]]->getdata(0));
	  $csv_param->load_Stream($rows ,0,"CSV");
	  $csv_param->set_first_node();
	  
	  $attrib = array();
	  $data = array();
	  
	  for($k = 0;$k < $csv_param->index_child();$k++)
	  {
	  $csv_param->child_node($k);
	  
	  $val = array('','','');
	  
	  	for($l = 0;$l < $csv_param->index_child();$l++)
	  	{
	  	$csv_param->child_node($l);
	  	
	  	switch ($csv_param->show_cur_attrib('NAME')) 
	  	{
		case 'uri':
	          $val[0] = $csv_param->show_cur_data(0);
	        break;
		case 'qName':
        	  $val[1] = $csv_param->show_cur_data(0);
        	break;
    		case 'value':
        	  $val[2] = $csv_param->show_cur_data(0);
        	break;
		}
		$csv_param->parent_node();
	  	}
	  	
	  if($val[0] == 'data')	
	  {
	  $data[intval($val[1])] = $val[2];
	  }
	  else
	  {
	  $attrib[$val[0] . '#' . $val[1]] = $val[2];
	  }

	  
	  $csv_param->parent_node();
	  }

	  /* end of part*/
	  
	  /**
	  *  if a stamp exists, than
	  *  replaces first number after hashcode
	  *  and goes to new stamp.
	  *  is needed for current treelist
	  */


    		if(strlen($stamp) > 1)
    		{
		$expl = explode( '.', $stamp );
		$expl[1] = strval($pos);
		$stamp = implode('.', $expl);
    		$xml->go_to_stamp($stamp);
		}
    	/* end of part*/

		if($xml->create_Ns_Node($node ,null ,$attrib) !== false)
		{
		$true = 'true';
		$table[8][$levellist[$curpos][$i]]->setdata($true,0);
		
		for($p = 0;$p < count($data); $p++)$xml->set_node_cdata($data[$p],$p);
		
		$hash = $xml->position_hash_pos();
		$table[7][$levellist[$curpos][$i]]->setdata($hash,0);
		}
		else
		{

		$table[8][$levellist[$curpos][$i]]->setdata($false,0);		
		}
		 
    	 }
    	 else
		$table[8][$levellist[$curpos][$i]]->setdata($false,0);    	    	
    	    
    	    
    	 level_tasklist($levellist,$table,$catched,$id,$system , $content );
  	}
  }


//intval($input[1][$iter - 1]->getdata(0))
}

/**
* helpfunc for service_create_node_ontology
* @param &$system : contains db and xml-obj
* @param $content : 2D array of csv file (not assoc)
* @param $curpos : single int value for current parent-node 
*/
function find_and_load_uri(&$system, $URI )
{
$db = $system->getSQLObj();
$xml = $system->getXMLObj();

$query = "SELECT * FROM tbl_surface_doc_overview WHERE tbl_surface_doc_overview.txt_doc_URI = '" . $URI . "';";

$rst = $db->get_rst($query);

$rst->first_ds();

// der einzige Aufrufer legt danach Knoten an: hier wird das AENDERN gefragt
if($rst->rst_num() > 0 && qp_namespace_allowed($system, $rst->value('tbl_surface_doc_overview.id'), true))

	
	if(is_file( $rst->value('tbl_surface_doc_overview.txt_doc_URL')))
	{ 	  
	//echo $xml->position_hash_pos() . ' ';
	
	return $xml->load($rst->value('tbl_surface_doc_overview.txt_doc_URL'),0,'XML'); 
	//$xml->set_first_node();
	
	}
	
return false;
}


function isLocked(&$system, $sector, $state)
{


}

/**
* Soll index.php gleich zu Beginn eine Sitzung starten? ([session] start)
*
*   always  ja, immer - der Bestand, und die Vorgabe, wenn nichts eingestellt ist
*   resume  nur, wenn der Browser schon einen Sitzungscookie mitbringt oder ein
*           Moduswechsel (__edit, __intern, __install) ausdruecklich eine verlangt.
*           Neu angelegt wird sonst nur ueber qp_session_open(): LOG_IN und das
*           Plugin Session.start.
*
* Wozu: ein Besucher, der nur liest, bekommt keinen Cookie. Ein Cookie entsteht erst
* durch eine Handlung, fuer die er unbedingt erforderlich ist (§ 25 Abs. 2 Nr. 2 TDDDG).
* __main bleibt draussen - es setzt nur zurueck, dafuer braucht es keine neue Sitzung.
*/
function qp_session_wanted($i = '')
{
	$art = defined('SESSION_START') ? strtolower(trim((string) SESSION_START)) : 'always';

	if('resume' !== $art) return true;

	if(isset($_COOKIE[session_name()]) && '' !== (string) $_COOKIE[session_name()]) return true;

	return in_array((string) $i, ['__edit', '__intern', '__install'], true);
}

/**
* Eine Sitzung oeffnen, falls noch keine laeuft.
*
* Was vor dem Oeffnen schon in $_SESSION stand (unter resume ein leeres Array, in das
* der Request bis hierher geschrieben haben kann), geht in die Sitzung mit hinein.
* Gespeichertes gewinnt nicht: eine NEUE Sitzung hat ohnehin nichts gespeichert.
*
* @param string $wer  steht in der Logzeile, wenn es nicht geht
* @return bool        true, wenn danach eine Sitzung laeuft
*/
function qp_session_open($wer = '')
{
	global $logger_class;

	if(PHP_SESSION_ACTIVE === session_status()) return true;

	/* Der Cookie ist ein Header. Lief schon Ausgabe, kann er nicht mehr gesetzt werden -
	*  session_start() wuerde dann nur warnen und eine Sitzung ohne Cookie fuehren, die
	*  beim naechsten Aufruf nicht wiederkommt. Lieber sagen, dass es nicht ging. */
	if(headers_sent($datei, $zeile))
	{
		if(is_object($logger_class))
			$logger_class->setAssert("Sitzung fuer \"$wer\" nicht geoeffnet: Ausgabe lief schon ab $datei:$zeile", 0);
		return false;
	}

	$vorher = (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : [];

	if(!session_start()) return false;

	foreach($vorher as $schluessel => $wert)
		if(!array_key_exists($schluessel, $_SESSION)) $_SESSION[$schluessel] = $wert;

	if(is_object($logger_class))
		$logger_class->setAssert("Sitzung geoeffnet fuer \"$wer\"", 5);

	return true;
}

function login(&$system, $user, $key)
{

global $_SESSION;
global $logger_class;

/* Anmelden IST der Grund fuer eine Sitzung - unter [session] start = resume ist hier
*  vielleicht noch keine offen. Ohne sie landeten die Anmeldedaten im leeren Array und
*  waeren mit dem Ende des Aufrufs weg; die Anmeldung schluege still fehl. */
qp_session_open('LOG_IN');

$decode_key = md5($key);

//extract db and xmlobject
$db = $system->getSQLObj();

//detects redundant entries and blocks on invalid name pass combinations
$db->SQL('SELECT
	tbl_user_management.ID,
	tbl_user_management.User,
	tbl_user_management.forename,
	tbl_user_management.surname,
	tbl_user_management.securityclass,
	tbl_group_management.groupname,
	tbl_group_management.groupdescription,
	tbl_group_management.sector
	FROM (`tbl_user_management` LEFT JOIN `tbl_user_to_group` ON `tbl_user_management`.id=`tbl_user_to_group`.user_id ) LEFT JOIN `tbl_group_management` ON `tbl_user_to_group`.group_id=`tbl_group_management`.id WHERE (`User` = "' . $db->escape($user) . '" AND `Key` = "' . $decode_key . '" ) ;');
if(($max = $db->sEffectNum()) == 0)return false;


$_SESSION['http://www.auster-gmbh.de/surface#id'] = $db->sResult(0,'tbl_user_management.ID');

$_SESSION['http://www.auster-gmbh.de/surface#user'] = $db->sResult(0,'tbl_user_management.User');

$_SESSION['http://www.auster-gmbh.de/surface#forename'] = $db->sResult(0,'tbl_user_management.forename');
$_SESSION['http://www.auster-gmbh.de/surface#surname'] = $db->sResult(0,'tbl_user_management.surname');
$_SESSION['http://www.auster-gmbh.de/surface#fullname'] = $db->sResult(0,'tbl_user_management.forename') . ' ' . $db->sResult(0,'tbl_user_management.surname');

$_SESSION['http://www.auster-gmbh.de/surface#securityclass'] = $db->sResult(0,'tbl_user_management.securityclass');
$_SESSION['http://www.auster-gmbh.de/surface#group'] = $db->sResult(0,'tbl_group_management.groupname');
$_SESSION['http://www.auster-gmbh.de/surface#groupdescription'] = $db->sResult(0,'tbl_group_management.groupdescription');
$_SESSION['http://www.auster-gmbh.de/surface#sector'] = ';' . $db->sResult(0,'tbl_group_management.sector') . ';';
for($i = 1; $max > $i ; $i++ )
{
$_SESSION['http://www.auster-gmbh.de/surface#group'] .= ';' . $db->sResult($i,'tbl_group_management.groupname');
$_SESSION['http://www.auster-gmbh.de/surface#groupdescription'] .= ';' . $db->sResult($i,'tbl_group_management.groupdescription');
$_SESSION['http://www.auster-gmbh.de/surface#sector'] .= $db->sResult($i,'tbl_group_management.sector') . ';';
}


                 	      $logger_class->setAssert("Set log in:\n ", 0) ;
				foreach( $_SESSION as $key => $value ) {
				     $logger_class->setAssert("SESSION[$key]=$value\n ", 0) ;
				} 

return true;
}

function logout()
{
unset($_SESSION['http://www.auster-gmbh.de/surface#id'] );
unset($_SESSION['http://www.auster-gmbh.de/surface#user']);
unset($_SESSION['http://www.auster-gmbh.de/surface#forename']);
unset($_SESSION['http://www.auster-gmbh.de/surface#surname']);
unset($_SESSION['http://www.auster-gmbh.de/surface#group']);
unset($_SESSION['http://www.auster-gmbh.de/surface#securityclass']);
unset($_SESSION['http://www.auster-gmbh.de/surface#groupdescription']);
unset($_SESSION['http://www.auster-gmbh.de/surface#sector']);
}

function boolString($bValue = false) {                      // returns string
  return ($bValue ? 'true' : 'false');
}



/**
* service_call_ontology_structure
* ----------------------------------------------------
* @param engine : Object to generate
*/
function service_call_ontology_structure( &$system , $URI )
{

$db = $system->getSQLObj();
$xml = $system->getXMLObj();


$tbl2 = $db->get_rst('SELECT id, txt_doc_name, txt_doc_URL, txt_doc_URI, txt_doc_label, txt_doc_comment FROM tbl_surface_doc_overview WHERE txt_doc_name = \'' . $URI . '\';');

$tbl2->first_ds();

$tbl1 = $db->get_rst('SELECT * FROM tbl_surface_doc_ref;');


for($i = 0;$i < 1;$i++)
{


}

$tbl1 = $db->get_rst('SELECT * FROM tbl_surface_doc_ref;');
$tbl2 = $db->get_rst('SELECT id, txt_doc_name, txt_doc_URL, txt_doc_URI, txt_doc_label, txt_doc_comment FROM tbl_surface_doc_overview;');


$tbl1->first_ds();

	$xml->setNewTree('http://www.auster-gmbh.de/system');
	$xml->set_definition_context('TYPE','XML');
	$xml->set_definition_context('MIME','<?xml version="1.0" encoding="UTF-8"?>');
	$xml->set_definition_context('DOC','');
	
		$namespace = array();
		$namespace['xmlns'] = 'http://www.auster-gmbh.de/system';
		$namespace['xmlns:owl'] = 'http://www.w3.org/2002/07/owl';
		$namespace['xmlns:rdf'] = 'http://www.w3.org/1999/02/22-rdf-syntax-ns';
		$namespace['xmlns:rdfs'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:xsd'] = 'http://www.w3.org/2000/01/rdf-schema';
		$namespace['xmlns:pedl'] = 'http://www.w3.org/2006/05/pedl-lib';
	
			$xml->createTree('http://qportal-project.org/regsys','rdf:RDF', $namespace);
		
				$xml->set_first_node();
		$stamp = $xml->position_stamp();
		
		$tmpstamp = $stamp;
		
		$xml->use_ns_def_strict(true);
		
		$attrib = array('rdf:about' => 'http://www.auster-gmbh.de/system');
		$xml->tag_open($this, "owl:Ontology", $attrib);
		$xml->tag_close($this, "owl:Ontology");
		
		$attrib = array('rdf:about' => '#CSVlist');
		$xml->tag_open($this, "rdfs:Literal", $attrib);				
		$xml->tag_close($this, "rdfs:Literal");
		
		$attrib = array('rdf:about' => '#ontology_order');
		$xml->tag_open($this, "CSVlist", $attrib);				
		$xml->tag_close($this, "CSVlist");
		
		$attrib = array('rdf:about' => '#ontology_list');
		$xml->tag_open($this, "CSVlist", $attrib);				
		$xml->tag_close($this, "CSVlist");
		
		
		$xml->tag_open($this, "ontology_order", $attrib);	
		$xml->cdata($this,$tbl1->getCSV());			
		$xml->tag_close($this, "ontology_order");
		
		
		$xml->tag_open($this, "ontology_list", $attrib);	
		$xml->cdata($this,$tbl2->getCSV());			
		$xml->tag_close($this, "ontology_list");


while(!$tbl2->EOF())
{
	if($URI == $tbl2->value('tbl_surface_doc_overview.txt_doc_name'))
	{
	break;
	}
	$tbl2->next_ds();
}
	//$help = $tbl2->db_field_list();
	
	//for($i = 0;$i<count($help);$i++)
	//{
	//	echo $help[$i] . '(' . $tbl2->value($help[$i]) . '), '; 
	//}
	
	
	
	//echo $tbl2->value('tbl_surface_doc_overview.id') . '-' . $tbl2->value('tbl_surface_doc_overview.txt_doc_name');
	//$help = $tbl1->db_field_list();
	//for($i = 0;$i<count($help);$i++)
	//{
	//	echo $help[$i] . '(' . $tbl1->value($help[$i]) . '), '; 
	//}




		
		//echo get_Class($xml);
	
		


		$xml->use_ns_def_strict(false);
		
		print($xml->save_Stream('UTF-8',true));
				
}

function create_from_existing_Ontology()
{}

function create_system()
{}

function trim_with_null($element)
{
	if(is_null($element))
		return "";
	else
		return trim($element);
}

/**
used from 
https://stackoverflow.com/questions/29176716/php-extract-string-between-delimiters-allow-duplicates
TODO modify for more finds in array with missing torkens
*/
function getInnerSubstring($string,$start = null, $end = null){
	
	$addStart = 0;
	$addEnd = 0;
	if(is_null($start)){$start = substr($string, 0, 1); $addStart -= 1;}
	if(is_null($end)){$end = substr($string, strlen($string) - 1, 1);$addEnd += 1;}
//	var_dump($start , $addStart, $end, $addEnd, $string);
//	echo "---------------------\n";
    $s = array();
        do
         {
             $startpos = strpos($string, $start) + strlen($start) + $addStart;
             $endpos = strpos($string, $end, $startpos) + $addEnd;
             $s[] = substr($string, $startpos, $endpos - $startpos);
                //remove entire occurance from string:
                $string =   str_replace(substr($string, strpos($string, $start), strpos($string, $end) +strlen($end)), '', $string);
//var_dump($startpos, $endpos, $s, $string);
//echo "#####################################\n";
        }
    while (strpos($string, $start)!== false && strpos($string, $end)!== false);


    return $s;

    }

?>
