<?php
/**
*	Erklaert die XML-Ausgabe Praefixe, die erst zur Laufzeit dazukamen? (2027-01-01)
*
*	Ohne Server:  php -d error_reporting=E_ERROR test/Integration/xmlns_declare.php
*
*	Dokument 0 bringt die Praefixe mit, in Dokument 1 werden Knoten eingehaengt, ohne
*	dass dort jemand etwas erklaert - so, wie ein Plugin es tut.
*/
require_once(__DIR__ . '/../bootstrap.php');

$ok = 0; $bad = 0;
function check($what, $is, $note = '')
{
	global $ok, $bad;
	$is ? $ok++ : $bad++;
	printf("[ %s ] %-44s %s\n", $is ? ' ok ' : 'FAIL', $what, $note);
}
function wellformed($xml)
{
	libxml_use_internal_errors(true);
	libxml_clear_errors();
	$doc = new DOMDocument();
	return $doc->loadXML($xml) && [] === libxml_get_errors() ? $doc : null;
}

/* zwei Baeume; $build haengt in den zweiten ein, zurueck kommt seine Ausgabe */
function output($first, $second, $build = null, $file = false)
{
	$tree = new xml_semantic();
	foreach(['first' => $first, 'second' => $second] as $id => $xml)
	{
		$tree->setNewTree($id);
		$source = '<?xml version="1.0" encoding="UTF-8"?>' . $xml;   // per Referenz
		$tree->load_Stream($source, 0, 'XML');
	}
	$tree->change_idx(1);
	$tree->set_first_node();
	if($build) $build($tree);
	$tree->change_idx(1);
	if(!$file) return $tree->save_Stream('UTF-8', false);
	$stream = fopen('php://temp', 'w+');
	$tree->save_file_stream($stream, 'UTF-8');
	rewind($stream);
	return stream_get_contents($stream);
}

$rdf   = 'xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns"';
$donor = '<rdf:RDF ' . $rdf . ' xmlns:ex="http://test.local/ex" xmlns:other="http://test.local/other"/>';
$plain = '<rdf:RDF ' . $rdf . '><rdf:Description rdf:about="http://test.local/a#x">Text</rdf:Description></rdf:RDF>';
$add   = function($tag, $attrib = []) {
	return function($tree) use ($tag, $attrib) { $tree->tag_open($tree, $tag, $attrib); $tree->tag_close($tree, $tag); };
};

$out = output($donor, $plain);
check('alles erklaert: nichts dazu', substr_count($out, 'xmlns:') === 1 && wellformed($out));

foreach(['Seite' => false, 'Datei' => true] as $name => $file)
{
	$out = output($donor, $plain, $add('ex:Thing'), $file);
	$doc = wellformed($out);
	check($name . ': Element, wohlgeformt', (bool) $doc);
	check($name . ': der richtige Namensraum', $doc && $doc->getElementsByTagNameNS('http://test.local/ex', 'Thing')->length === 1);
	check($name . ': einmal, am ersten Knoten', substr_count($out, 'xmlns:ex=') === 1 && $doc && $doc->documentElement->hasAttribute('xmlns:ex') );
	check($name . ': Unbenutztes bleibt draussen', !str_contains($out, 'test.local/other'));
}

$out = output($donor, $plain, function($tree) use ($add) { $add('ex:A')($tree); $add('other:B')($tree); $add('ex:C')($tree); });
check('zwei Praefixe, mehrere Knoten', wellformed($out) && substr_count($out, 'xmlns:') === 3);

$out = output($donor, $plain, $add('rdf:Description', ['ex:note' => 'ja']));
$doc = wellformed($out);
check('Praefix nur an einem Attribut', $doc && str_contains($out, 'xmlns:ex="http://test.local/ex"'));

$out = output($donor, '<rdf:RDF ' . $rdf . '/>', $add('ex:Thing'));
check('leere Wurzel', (bool) wellformed($out));

$local = '<rdf:RDF ' . $rdf . '><in:A xmlns:in="http://test.local/in"><in:B/></in:A></rdf:RDF>';
$out = output($donor, $local);
check('unten erklaert: bleibt dort', wellformed($out) && substr_count($out, 'xmlns:in=') === 1 && !preg_match('/<rdf:RDF[^>]*xmlns:in=/', $out));

$out = output($donor, '<rdf:RDF ' . $rdf . ' xml:lang="de"/>');
check('xml: wird nie erklaert', wellformed($out) && !str_contains($out, 'xmlns:xml'));

$both = output($donor, $plain, function($tree) use ($add) {
	$add('ex:A')($tree);
	$tree->prefixes['ex'][] = 'http://test.local/second';
	$add('ex:B')($tree);
});
check('ein Praefix, zwei Namensraeume: der erste', substr_count($both, 'xmlns:ex=') === 1 && str_contains($both, 'xmlns:ex="http://test.local/ex"'));

echo str_repeat('-', 78), "\n", $ok, ' gelaufen, ', $bad, " fehlgeschlagen\n";
exit($bad ? 1 : 0);
