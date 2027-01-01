<?php
/**
*	Zeichensaetze: wo kommt ein Umlaut richtig an, und wo geht er WIE kaputt? (2027-01-01)
*
*	php -d error_reporting=E_ERROR test/Integration/encoding_matrix.php
*
*	Jede Zeile ist eine Spielart. Rot heisst: hier geht ein Zeichen kaputt - und die
*	Zeile sagt, auf welche Weise:
*
*	  1x zu oft nach UTF-8     aus ue wurde A-Tilde + 1/4, ein Schritt wandelt Fertiges um
*	  Latin-Bytes statt UTF-8  ein Schritt fehlt
*	  Zeichen verloren         das Ziel kennt das Zeichen nicht, dort steht '?'
*
*	Massstab fuer Dokumente ist, was ein unbeteiligter XML-Leser (libxml) in derselben
*	Quelle liest. LUEGT der Kopf (sagt ISO, enthaelt UTF-8), ist also auch das
*	Verdrehte "richtig": der Fehler steht dann in der Datei, nicht im Kern.
*
*	Die Datenbank wird nur ueber eine TEMPORARY TABLE benutzt; ohne Verbindung wird der
*	Teil als uebersprungen gemeldet.
*/
require_once(__DIR__ . '/../bootstrap.php');
require_once(__DIR__ . '/../../mod_lib.php');
require_once(__DIR__ . '/../../classes/class_database.php');
require_once(__DIR__ . '/../../classes/array_merge_recursive_distinct.php');
libxml_use_internal_errors(true);

const LATIN = 'Müller Straße';
const EURO  = 'Müller 5 €';
const RDF   = 'xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns"';

$ok = 0; $bad = 0; $skip = 0;

function twice($text, $times)
{
	while($times--) $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
	return $text;
}

/* Wie ist $is aus $want entstanden? */
function diagnose($is, $want)
{
	if($is === $want) return 'richtig';
	if('' === (string) $is) return 'leer';
	foreach([1, 2, 3] as $n) if($is === twice($want, $n)) return $n . 'x zu oft nach UTF-8';
	foreach(['ISO-8859-1', 'ISO-8859-15', 'Windows-1252'] as $enc)
	{
		if($is === mb_convert_encoding($want, $enc, 'UTF-8')) return 'Latin-Bytes statt UTF-8';
		if($is === mb_convert_encoding($want, 'UTF-8', $enc)) return '1x zu oft nach UTF-8 (' . $enc . ')';
	}
	if($is === preg_replace('/[^\x00-\x7F]/u', '?', $want)
	|| $is === str_replace('€', '?', $want)) return 'Zeichen verloren';
	return 'anders falsch';
}

function head($title) { echo "\n== ", $title, "\n"; }

function row($what, $is, $want, $note = '')
{
	global $ok, $bad;
	$how  = diagnose($is, $want);
	$good = 'richtig' === $how;
	$good ? $ok++ : $bad++;
	$show = mb_check_encoding((string) $is, 'UTF-8') ? preg_replace('/\p{C}/u', '·', (string) $is) : 'hex ' . bin2hex($is);
	printf("[ %s ] %s %s%s\n", $good ? ' ok ' : 'FAIL', mb_str_pad($what, 50), $good ? $how : mb_str_pad($how, 38) . $show,
		'' === $note ? '' : '   (' . $note . ')');
}

/* Fuehrt $run aus; eine Ausnahme ist ein Ergebnis, kein Abbruch. */
function attempt($run)
{
	ob_start();
	try { $res = $run(); } catch(Throwable $e) { $res = 'AUSNAHME ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 70); }
	$echo = ob_get_clean();
	return [$res, $echo];
}

function decl($enc) { return '<?xml version="1.0"' . ($enc ? ' encoding="' . $enc . '"' : '') . '?>'; }

function document($enc, $bytes, $word)
{
	$xml = '<rdf:RDF ' . RDF . '><rdf:Description rdf:about="http://t.local/a#x" rdf:label="' . $word . '">' . $word
		. '</rdf:Description></rdf:RDF>';
	return decl($enc) . mb_convert_encoding($xml, $bytes, 'UTF-8');
}

function tree($xml, $file = false)
{
	$tree = new xml_semantic();
	if($file)
	{
		$name = tempnam(sys_get_temp_dir(), 'qpenc');
		file_put_contents($name, $xml);
		try { $tree->load($name, 0, 'XML'); } finally { unlink($name); }
	}
	else
	{
		$tree->setNewTree('probe');
		$tree->load_Stream($xml, 0, 'XML');
	}
	$tree->change_idx(0);
	$tree->set_first_node();
	return $tree;
}

/* Text und Attribut des ersten Kindes, wie sie im Baum STEHEN */
function inside($tree)
{
	$node = $tree->show_xmlelement()->getRefnext(0);
	return [implode('', array_map('strval', (array) $node->getdata())), $node->get_attribute('rdf:label')];
}

/* dasselbe, wie ein Fremder es aus einer Ausgabe LIEST; null = nicht lesbar */
function outside($xml)
{
	libxml_clear_errors();
	$doc = new DOMDocument();
	if(!$doc->loadXML($xml)) return null;
	$node = $doc->getElementsByTagName('Description')->item(0);
	return [$node->textContent, $node->getAttribute('rdf:label')];
}

function written($tree, $format)
{
	$stream = fopen('php://temp', 'w+');
	$tree->save_file_stream($stream, $format);
	rewind($stream);
	return stream_get_contents($stream);
}

/* ------------------------------------------------------------------ Dokumente */
$sources = [
	'Kopf UTF-8, Bytes UTF-8'          => ['UTF-8', 'UTF-8', EURO],
	'kein encoding, Bytes UTF-8'       => ['', 'UTF-8', EURO],
	'Kopf ISO-8859-1, Bytes Latin'     => ['ISO-8859-1', 'ISO-8859-1', LATIN],
	'Kopf iso-8859-1 klein, Latin'     => ['iso-8859-1', 'ISO-8859-1', LATIN],
	'Kopf ISO-8859-15, Bytes dazu (€)' => ['ISO-8859-15', 'ISO-8859-15', EURO],
	'Kopf windows-1252, Bytes dazu (€)'=> ['windows-1252', 'Windows-1252', EURO],
	'KOPF LUEGT: sagt ISO, ist UTF-8'  => ['ISO-8859-1', 'UTF-8', LATIN],
];

head('1. Einlesen: was steht danach im Baum?');
foreach($sources as $name => [$enc, $bytes, $word])
{
	$xml  = document($enc, $bytes, $word);
	$want = outside($xml);
	$note = $want[0] === $word ? '' : 'Datei selbst falsch: ' . preg_replace('/\p{C}/u', '·', $want[0]);
	foreach(['Text' => false, 'Datei' => true] as $way => $file)
	{
		[$is] = attempt(fn() => inside(tree($xml, $file)));
		if(!is_array($is)) { row("$name, $way", $is, $want[0], $note); continue; }
		row("$name, $way: Inhalt", $is[0], $want[0], $note);
		row("$name, $way: Attribut", $is[1], $want[1]);
	}
}
foreach(['UTF-8', ''] as $enc)
{
	[$is, $echo] = attempt(fn() => tree(document($enc, 'ISO-8859-1', LATIN)) ? 'angenommen' : '');
	row('Kopf ' . ($enc ?: 'fehlt') . ', Bytes Latin: wird gemeldet', '' !== $echo ? 'gemeldet' : 'still ' . $is, 'gemeldet', 'kein gueltiges XML');
}

head('2. Ausgeben: was liest ein Fremder? (Quelle UTF-8, im Baum richtig)');
foreach(['UTF-8', 'ISO-8859-1', ''] as $format)
	foreach([LATIN, EURO] as $word)
	{
		[$out] = attempt(fn() => tree(document('UTF-8', 'UTF-8', $word))->save_Stream($format, false));
		row('Ausgabe als ' . ($format ?: '(wie Quelle)') . ': ' . $word, outside($out)[0] ?? $out, $word);
	}
[$out] = attempt(fn() => tree(document('', 'UTF-8', LATIN))->save_Stream('', false));
row('kein encoding in der Quelle, Ausgabe (wie Quelle)', outside($out)[0] ?? $out, LATIN);

head('3. Rundreise: lesen, in die Datei schreiben, wieder lesen - zweimal');
foreach($sources as $name => [$enc, $bytes, $word])
{
	$xml  = document($enc, $bytes, $word);
	$want = outside($xml)[0];
	foreach([1, 2] as $round)
	{
		[$out] = attempt(fn() => written(tree($xml), ''));
		$read  = outside($out);
		row($name . ', Runde ' . $round, $read[0] ?? $out, $want);
		if(null === $read) break;
		$xml = $out;
	}
}

head('4. Zur Laufzeit dazu: UTF-8-Text in einen Baum (Plugin, Formular, Datenbank)');
foreach(['UTF-8' => 'UTF-8', 'ISO-8859-1' => 'ISO-8859-1'] as $enc => $bytes)
	foreach(['cdata()' => function($t) { $t->tag_open($t, 'rdf:li', []); $t->cdata($t, LATIN); $t->tag_close($t, 'rdf:li'); },
	         'Attribut in tag_open()' => function($t) { $t->tag_open($t, 'rdf:li', ['rdf:label' => LATIN]); $t->tag_close($t, 'rdf:li'); },
	         'setdata() am Knoten' => function($t) { $t->show_xmlelement()->getRefnext(0)->setdata(LATIN, 0); }] as $way => $add)
	{
		[$is] = attempt(function() use ($enc, $bytes, $add, $way) {
			$t = tree(document($enc, $bytes, 'x'));
			$add($t);
			$t->change_idx(0);
			$t->set_first_node();
			$root = $t->show_xmlelement();
			if('setdata() am Knoten' === $way) return (string) $root->getRefnext(0)->getdata(0);
			$node = $root->getRefnext(1);
			return 'cdata()' === $way ? (string) $node->getdata(0) : $node->get_attribute('rdf:label');
		});
		row('Baum mit Kopf ' . $enc . ', ' . $way, $is, LATIN);
	}

head('5. CSV: hat keinen Kopf, niemand sagt den Zeichensatz an');
foreach(['UTF-8', 'ISO-8859-1'] as $bytes)
{
	[$is] = attempt(function() use ($bytes) {
		$csv = mb_convert_encoding("Name;Ort\n" . LATIN . ';Köln', $bytes, 'UTF-8');
		$t = new xml_semantic();
		$t->setNewTree('csv');
		$t->load_Stream($csv, 0, 'CSV');
		$t->change_idx(0);
		$t->set_first_node();
		return (string) $t->show_xmlelement()->getRefnext(0)->getRefnext(0)->getdata(0);
	});
	row('CSV in ' . $bytes, $is, LATIN);
}

/* ------------------------------------------------------------------ Datenbank */
head('6. Datenbank: Spalte x Verbindung (TEMPORARY TABLE)');

$ini = array_replace_recursive(
	parse_ini_file(__DIR__ . '/../../config/default.ini', true, INI_SCANNER_RAW) ?: [],
	@parse_ini_file(__DIR__ . '/../../config/config.ini', true, INI_SCANNER_RAW) ?: [])['database'];
$clean = fn($key) => trim((string) ($ini[$key] ?? ''), " \"'");

[$db] = attempt(fn() => new database($clean('URL'), $clean('User'), $clean('PWST'), $clean('db_name'), 'utf8mb4'));
if(!$db instanceof database || !isset($db->db))
{
	$skip++;
	echo "[ -- ] uebersprungen: keine Verbindung\n";
}
else
{
	$db->db->query('CREATE TEMPORARY TABLE tmp_qp_encoding (id INT PRIMARY KEY AUTO_INCREMENT,
		c_latin1 VARCHAR(60) CHARACTER SET latin1, c_utf8mb3 VARCHAR(60) CHARACTER SET utf8mb3,
		c_utf8mb4 VARCHAR(60) CHARACTER SET utf8mb4)');
	$columns = ['c_latin1', 'c_utf8mb3', 'c_utf8mb4'];

	/* die Wahrheit, am Wrapper vorbei: was STEHT in der Spalte, als UTF-8 */
	$stored = function($column) use ($db) {
		$db->db->set_charset('utf8mb4');
		return hex2bin($db->db->query("SELECT HEX(CONVERT($column USING utf8mb4)) FROM tmp_qp_encoding")->fetch_row()[0] ?? '');
	};
	$fill = function($connection, $word) use ($db, $columns) {
		$db->db->query('DELETE FROM tmp_qp_encoding');
		$db->set_db_encode($connection);
		$db->SQL('INSERT INTO tmp_qp_encoding (' . implode(',', $columns) . ") VALUES ('$word','$word','$word')");
	};
	$read = function($connection, $column) use ($db) {
		$db->set_db_encode($connection);
		$rst = $db->get_rst("SELECT $column FROM tmp_qp_encoding");
		$rst->first_ds();
		return (string) $rst->value('tmp_qp_encoding.' . $column);
	};

	foreach(['utf8', 'utf8mb4', 'latin1'] as $connection)
		foreach($columns as $column)
		{
			$fill('utf8mb4', EURO);
			[$is] = attempt(fn() => $read($connection, $column));
			row("lesen: $column ueber $connection", $is, EURO);
		}
	foreach(['utf8', 'utf8mb4', 'latin1'] as $connection)
		foreach($columns as $column)
		{
			[$is] = attempt(function() use ($fill, $stored, $connection, $column) { $fill($connection, EURO); return $stored($column); });
			row("schreiben: $column ueber $connection", $is, EURO);
		}
	$fill('latin1', LATIN);
	[$is] = attempt(fn() => $read('latin1', 'c_utf8mb4'));
	row('schreiben UND lesen ueber latin1', $is, LATIN, 'zwei Fehler heben sich auf, in der Tabelle steht: ' . preg_replace('/\p{C}/u', '·', $stored('c_utf8mb4')));

	foreach(['UTF-8', 'ISO-8859-1'] as $name)
	{
		$db->set_db_encode('latin1');        // Ausgangslage, damit ein stilles Nichts auffaellt
		[$is] = attempt(function() use ($db, $name) { $db->set_db_encode($name); return 'Verbindung: ' . $db->get_db_encode(); });
		row('dbEncode "' . $name . '", wie es in Dokumenten steht', $is, 'Verbindung: ' . ('UTF-8' === $name ? 'utf8mb4' : 'latin1'));
	}
	$db->db->query('DROP TEMPORARY TABLE tmp_qp_encoding');
}

echo str_repeat('-', 78), "\n", $ok, ' richtig, ', $bad, ' falsch, ', $skip, " uebersprungen\n";
exit($bad ? 1 : 0);
