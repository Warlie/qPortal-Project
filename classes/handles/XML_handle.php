<?php

/**  Aufstellung der functionen des XML objektes
*   
*/

class XML_handle extends Interface_handle 
{

	
	private $parser;
	
	function parse_document($source)
	{
	//$this->base_object->test_consistence();
		$is_obj = ($source instanceof FileHandle);
		//$is_obj = is_subclass_of($source, 'FileHandle');
		$this->parse_document_neu($source);		
//		if(!$is_obj)
		//$this->parser = xml_parser_create_ns();
		$this->parser = xml_parser_create('UTF-8');

            xml_parser_set_option( $this->parser, XML_OPTION_CASE_FOLDING, $this->attribute_values['XML_OPTION_CASE_FOLDING'] );
			//xml_parser_set_option( $this->parser, XML_OPTION_TARGET_ENCODING, 'ISO-8859-1' );
            //xml_set_object($this->parser, $this->base_object);
			
			
            xml_set_element_handler($this->parser, [$this->base_object, "tag_open"], [$this->base_object, "tag_close"]);
            xml_set_character_data_handler($this->parser, [$this->base_object, "cdata"]);
            xml_set_external_entity_ref_handler($this->parser, [$this->base_object, "tag_entity"]);
			xml_set_notation_decl_handler($this->parser, [$this->base_object, "tag_notation"]);
			xml_set_unparsed_entity_decl_handler($this->parser, [$this->base_object, "tag_up_entity"]);
			xml_set_processing_instruction_handler($this->parser, [$this->base_object, "tag_instruction_entry"]);
			/* Kommentare kommen bei expat NUR hier an - ohne ihn verwarf der Parser sie
			*  schon beim Lesen, und __save_back schrieb ein Dokument ohne sie zurueck. */
			xml_set_default_handler($this->parser, [$this->base_object, "tag_default"]);
		
			

		
		if(!$is_obj)
			{

				$allRows = explode("\n",$source); 
				if(!xml_parse($this->parser, $source)){
                        
                                
					$lineNum = xml_get_current_line_number($this->parser);
					echo xml_error_string(xml_get_error_code($this->parser));
					echo $lineNum;
					echo ' in rowcontent:' . $allRows[$lineNum-1] . '<br>';
					return 2;


				}
				
			}
			else
			{
				if(!$source->toPos(0))echo 'Error on reseting pointer in "CSV_handle" in line 61!';
				$i = 1;
				
				while($source->eof())
				{
				
				if (!xml_parse($this->parser, $source->get_line())) {
                        
                                
					$lineNum = xml_get_current_line_number($this->parser);
					echo xml_error_string(xml_get_error_code($this->parser));
					echo $lineNum;
					echo ' in rowcontent:' . $allRows[$lineNum-1] . '<br>';
					return 2;


				}
				$i++;
				}
				$source->close_File();
			}
		
		
		if (is_resource($this->parser)) {
			xml_parser_free($this->parser);
    	}

		unset($this->parser);
		return 0;
		
	}
	
    function parse_document_neu($source)
    {
        $reader = new XMLReader();

        // Überprüfen, ob die Quelle eine Datei oder ein String ist und die
        // entsprechende XMLReader-Methode verwenden.
        if (is_file($source)) {
            $reader->open($source);
        } else {
            $reader->xml($source);
        }

        // Schema-Validierung aktivieren, falls ein Schema definiert ist.
        /*
        if ($this->schema) {
            libxml_use_internal_errors(true);
            if (!$reader->setSchema($this->schema)) {
                $errors = libxml_get_errors();
                libxml_clear_errors();
                var_dump($errors);
                throw new Exception('Schema-Validierung fehlgeschlagen während des Setups.' . $errors->message);
            }
        }
        */
        /*
        // Die XML-Knoten einlesen und an die entsprechenden Handler-Methoden
        // in Ihrer Basisklasse ($this->base_object) weiterleiten.
        while ($reader->read()) {
            switch ($reader->nodeType) {
                case XMLReader::ELEMENT:
                    // Handler für das Öffnen eines Tags aufrufen
                    $attributes = [];
                    if ($reader->hasAttributes) {
                        while ($reader->moveToNextAttribute()) {
                            // Namen und Wert des Attributs auslesen
                            $attributes[$reader->name] = $reader->value;
                        }
                    }
                    // Wichtig: die originalen Handler-Methoden Ihrer XML-NS-Klasse aufrufen
                    $this->base_object->tag_open(null, $reader->name, $attributes);
                    break;

                case XMLReader::END_ELEMENT:
                    // Handler für das Schließen eines Tags aufrufen
                    $this->base_object->tag_close(null, $reader->name);
                    break;
                    
                case XMLReader::TEXT:
                case XMLReader::CDATA:
                    // Handler für Text- und CDATA-Daten aufrufen
                    $cdata = $reader->value;
                    $this->base_object->cdata(null, $cdata);
                    break;
            }
        }
*/
        // Nach dem Parsen die Validierungsfehler abrufen und verarbeiten.
        if ($this->schema) {
            $errors = libxml_get_errors();
            libxml_clear_errors();
            if (count($errors) > 0) {
                // Sie können die Fehler hier genauer analysieren und handhaben
                throw new Exception('Validierungsfehler gefunden: ' . print_r($errors, true));
            }
        }

        $reader->close();
        return 0; // Erfolg
    }

	
	private $bool_first_tag = true; 
	
	private function positionstamp($mod)
	{
	
	//if($mod)
	if($mod <> 'TRACE')return '';
	if($this->bool_first_tag)
	{
	$this->bool_first_tag = false;
	
		return ' xmlns:sg="http://www.auster-gmbh.de/surface-generator-lib#" sg:p="' . $this->base_object->position_hash_pos() . '" ';
	
	}
	//echo $this->base_object->position_hash_pos() . "\n";
	// echo $this->back->position_path_map(); $this->base_object->position_stamp()
	return ' sg:p="' . $this->base_object->position_hash_pos() . '" ';
	}
	
	function save_back($format,$send_header = false)
	{
		
		$encoding = $format;
		
		$quotes = false;
		if($this->attribute_values['XML_OPTION_ESCAPE_DQUOTE'])
			$quotes = true;
		
		
		/**
		*
		*
		*/
		$printall = false;
		if( $this->attribute_values['OUTPUT'] == 'ALL')
		{
		$printall = true;
		
		}
		
      $modus = "";
      if($this->attribute_values['MODUS']) $modus = $this->attribute_values['MODUS'];
		
      switch ($format)
      {
      case 'HTML': $arg = 'ISO-8859-5';
      break;
      case 'UTF-8': $arg = 'UTF-8';
      }

	

      $nl = chr(13) . chr(10);
            
       $res = '<?xml';        
      
              foreach ($this->base_object->MIME[$this->base_object->idx] as $key => $ele)
                {
                        if($key == 'name'); //$res .= strtolower($ele) . ' ';
                        else
                        {
                        	if($key == "encoding")
                        	{
                        		// TODO format can be null 
                        		if($encoding == '')
                        			$encoding = $ele;
                        		
                        		
                        		$res .= ' ' . $key . '="' . $encoding  . '"';

                        	}
                        	else
                        		$res .= ' ' . $key . '="' . $ele  . '"';
 
                        }
                }
      
      $res .= "?>$nl";

      
              foreach ($this->base_object->INSTR[$this->base_object->idx] as $key => $ele)
                {
                	$res .= '<?' . $ele['target'] . " " . $ele['data'] . "?>$nl";

                }

      
      //if($this->base_object->DOC[$this->base_object->idx] <> '')echo $this->base_object->DOC[$this->base_object->idx];
      if(($this->base_object->DOC[$this->base_object->idx] <> '') && !is_array($this->base_object->DOC[$this->base_object->idx]))$res .= $this->base_object->DOC[$this->base_object->idx];

      /* Kommentare nur in eine DATEI (save_file_stream setzt COMMENTS). Seite und Datei
      *  laufen beide hier durch - ohne die Weiche bekaeme der Besucher jeden Kommentar
      *  aus Huelle und Seiten. */
      $komm = !empty($this->attribute_values['COMMENTS']);
      if($komm)
      	foreach($this->base_object->COMMENTS[$this->base_object->idx]['vor'] ?? [] as $kom)
      		$res .= '<!--' . $kom . '-->' . $nl;


/**
*
*
*/
if($printall)
{
$res .=  '<root>';
$start = 0;
$stop = $this->base_object->doc_many() - 1;
//echo $this->base_object->doc_many();
}
else
{
$start = $this->base_object->cur_idx();
$stop = $this->base_object->cur_idx() + 1;
}
//echo $this->base_object->doc_many();

for($ic = $start;$ic < $stop ; $ic++)
{
$end = false;
	$this->root_end = null;
	$this->undeclared = [];
	$this->base_object->change_idx($ic);

	                        $deep[$this->base_object->idx]=0;
                                $i = 30000;
                                $end = false;

                                $reset=true;

/* */
                              $this->base_object->set_first_node();

                              //fputs ($fp, "\n<ul>\n");


$myhelp = 0;
 while(!$end){
 //schaltet den pointer zurück, wenn ein neuer knoten betreten wird
 if($reset)$this->base_object->reset_pointer();

  //testet, ob es weitere knoten gibt
  if($this->base_object->index_child()>0){

   //schreibt die eingabe
   if(-1 == $this->base_object->show_pointer()){
   	   
   	//   set_read_event
//echo $this->base_object->cur_node() . "\n";
    $res .=  $this->start_tag($format, $modus, strlen($res)) . '>';
    $res .=  $this->slot_out(0, $quotes, $komm);
    $reset = true;

     if(!$this->base_object->child_node(0)) 
      {
       if(is_null($this->base_object->show_xmlelement()))$this->base_object->parent_node();
        $this->base_object->show_xmlelement()->giveOutOverview();
        throw new ErrorException('Consistence-Error in ' 
         . $this->base_object->cur_node() . ' on position-stamp ' 
         . $this->base_object->position_stamp() . ' current historypointer is on "'
         . $this->base_object->show_pointer() . '" and '
         . $this->base_object->index_child() .  ' child(s) ' . "\n", 0,1,'XML_handle.php',1);
      }

                                                                       
        $deep[$this->base_object->idx]++;
      }elseif((($this->base_object->index_child()-1) > $this->base_object->show_pointer()) ){
                                                                       
       $res .=  $this->slot_out($this->base_object->show_pointer()+1, $quotes, $komm);
       $reset = true;
       $check = $this->base_object->child_node($this->base_object->show_pointer() + 1);
       $deep[$this->base_object->idx]++;
                                                                                
       if(!$check){
       //echo 'booh';
       $res .=  '<!-- ' . "unerlaubte aktion, fehler beim konvertieren:" . $this->base_object->cur_node() . ' -->';
       //die("unerlaubte aktion, fehler beim konvertieren:" . $this->base_object->cur_node());
                                                                        $end = !$this->base_object->parent_node();
                                                                        $deep[$this->base_object->idx]--;
                                                                        $reset = false;        
             
                                                                   }

       }else{

        $res .=  $this->slot_out($this->base_object->show_pointer()+1, $quotes, $komm);

        $res .=  '</' .  $this->base_object->cur_node() . '>';

        $end = !$this->base_object->parent_node();

        $deep[$this->base_object->idx]--;
        $reset = false;
        }
                                        
        }else{

                                                                        if(-1 == $this->base_object->show_pointer()){
                                                                        $res .=  $this->start_tag($format, $modus, strlen($res));}
                                                                                /* Ein Blatt, das nur einen Kommentar traegt, braucht >…</x> statt /> */
                                                                                if( '' <>( $this->base_object->show_cur_data($this->base_object->show_pointer()+1))
                                                                                 || ($komm && is_object($this->base_object->show_xmlelement())
                                                                                     && [] !== $this->base_object->show_xmlelement()->comments_at($this->base_object->show_pointer()+1)) )
                                                                                {
                                                                                $res .=  '>' . $this->slot_out($this->base_object->show_pointer()+1, $quotes, $komm);
                                                                                $res .=  '</' .  $this->base_object->cur_node() . '>';   // str_repeat (" ", 2*$deep[$this->idx])
                                                                                }
                                                                                else
                                                                                $res .=  '/>';
                                                                        $end = !$this->base_object->parent_node();
                                                                        $deep[$this->base_object->idx]--;
                                                                        $reset = false;
                                                                        //echo 'hallo';

                                        }

                                }
                                $res = $this->declare_missing($res);
                                $res .= "\n";
      if($komm)
      	foreach($this->base_object->COMMENTS[$this->base_object->idx]['nach'] ?? [] as $kom)
      		$res .= '<!--' . $kom . '-->' . $nl;
}
if($printall) $res .=  '</root>';


	$this->bool_first_tag = true;

	//convert_to_XML(

			/* Ein Kopf ohne encoding heisst nach der XML-Norm UTF-8, und so steht es im Baum.
			*  Bis 2027-01-01 ging hier '' weiter, und das Umwandeln warf einen ValueError. */
			return $this->base_object->convert_to_XML($res, '' === (string) $encoding ? 'UTF-8' : $encoding, true);
		
	}
	
/* Praefixe, die im Dokument benutzt, aber nirgends erklaert sind (2027-01-01).
*  Wer zur Laufzeit Knoten einhaengt (RstTurtle: person:NaturalPerson), traegt seine
*  xmlns an einem eigenen rdf:RDF, und das faellt beim Einfuegen weg - die Ausgabe war
*  dann kein wohlgeformtes XML. Der Durchlauf merkt sich, was fehlt, und traegt es am
*  ENDE am ersten Knoten nach. Die Adresse nennt der Knoten selbst, nicht
*  prefixes[]: dort gewinnt das zuletzt geladene Dokument. Ist alles erklaert, bleibt
*  die Ausgabe byte-gleich. */
private $root_end = null;       // Stelle hinter dem Starttag des ersten Knotens, ohne '>'
private $undeclared = [];       // Praefix => Namensraum

private function start_tag($format, $modus, $at)
{
	$b   = $this->base_object;
	$tag = '<' . $b->cur_node() . $b->all_attrib_axo($format) . $this->positionstamp($modus);

	if(is_null($this->root_end)) $this->root_end = $at + strlen($tag);
	if(is_object($node = $b->show_xmlelement())) $this->note_prefixes($node);

	return $tag;
}

private function note_prefixes($node)
{
	$used = [[$node->name, $node]];
	foreach($node->attrib ?? [] as $key => $attribute)
		$used[] = [(string) $key, $attribute];

	foreach($used as [$name, $owner])
	{
		if(false === ($pos = strpos((string) $name, ':'))) continue;
		$prefix = substr($name, 0, $pos);
		if(in_array(strtolower($prefix), ['xml', 'xmlns'], true)) continue;

		for($up = $node; is_object($up); $up = $up->getRefprev())
			if(isset($up->attrib['xmlns:' . $prefix])) continue 2;

		$ns = is_object($owner) ? (string) $owner->namespace : '';
		if('' === $ns || 'default' === $ns) continue;   // niemand weiss, was gemeint ist

		if(($this->undeclared[$prefix] ?? $ns) !== $ns)
		{
			global $logger_class;
			$logger_class->setAssert('XML-Ausgabe: Praefix "' . $prefix . '" steht fuer "'
				. $this->undeclared[$prefix] . '" und fuer "' . $ns . '", erklaert wird nur der erste', 0);
			continue;
		}
		$this->undeclared[$prefix] = $ns;
	}
}

private function declare_missing($res)
{
	$xmlns = '';
	foreach($this->undeclared as $prefix => $ns)
		$xmlns .= ' xmlns:' . $prefix . '="' . htmlspecialchars($ns, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"';

	return ('' === $xmlns) ? $res : substr_replace($res, $xmlns, $this->root_end, 0);
}

/* Ein Textbehaelter des aktuellen Knotens. Ohne Kommentare genau wie bisher. Mit
*  Kommentaren wird der Text an deren Stellen GETEILT und jedes Stueck einzeln durch
*  setcdata_tag geschickt - ein Kommentar in die fertige Zeichenkette geschoben stuende
*  sonst innerhalb von <![CDATA[ ]]> und waere nur noch Text. Leere Stuecke entfallen.
*  Eine Stelle hinter dem Textende (der Text wurde seitdem ersetzt) wird aufs Ende
*  gekappt: der Kommentar rutscht nach hinten, verloren geht er nicht. */
private function slot_out($slot, $quotes, $komm)
{
	$b    = $this->base_object;
	$text = $b->show_cur_data($slot);
	$cd   = $b->show_curtag_cdata();

	if(!$komm || !is_object($knoten = $b->show_xmlelement())
	|| [] === ($liste = $knoten->comments_at($slot)))
		return $b->setcdata_tag($text, $cd, $quotes);

	if(!is_string($text))
		$text = is_object($text) ? '' : (string) $text;

	$res = '';
	$ab  = 0;
	foreach($liste as [$stelle, $kom])
	{
		$stelle = max($ab, min(intval($stelle), strlen($text)));
		$stueck = substr($text, $ab, $stelle - $ab);
		if('' !== $stueck) $res .= $b->setcdata_tag($stueck, $cd, $quotes);
		$res .= '<!--' . $kom . '-->';
		$ab = $stelle;
	}
	$rest = substr($text, $ab);
	if('' !== $rest) $res .= $b->setcdata_tag($rest, $cd, $quotes);

	return $res;
}

function save_stream_back(&$stream, $format,$send_header = false)
{
				
				return (false !== fwrite($stream, $this->save_back($format)));

}
	
/** Eine Option aus dem Beschreibungstext, wie bei CSV und TURTLE: "XML;download:bestand.owl".
*   Der Wert bleibt, wie er dasteht (ein Dateiname hat Gross- und Kleinschreibung); null, wenn sie fehlt.
*/
function option($name)
{
	$parts = explode(';', (string)($this->base_object->TYPE[$this->base_object->idx] ?? ''));
	for($i = 1;$i < count($parts);$i++)
	{
		$pair = explode(':', $parts[$i], 2);
		if(count($pair) == 2 && strtolower(trim($pair[0])) === strtolower($name))
			return trim($pair[1]);
	}
	return null;
}

/** Die Kopfzeilen fuer "als Datei ausliefern", oder null ohne die Option download.
*/
function download_header()
{
	if(is_null($name = $this->option('download')))
		return null;

	$name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($name));
	if($name === '' || $name === '.' || $name === '..')
		$name = 'download.xml';
	$mime = $this->option('mime');
	if(is_null($mime) || !preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#', $mime))
		$mime = 'application/xml';

	return array(
		'Content-Type: ' . $mime . '; charset=UTF-8',
		'Content-Disposition: attachment; filename="' . $name . '"',
		'Cache-Control: no-cache, no-store, must-revalidate');
}

function send_header()
{
	/* Als Datei ausliefern (STW 2026-10-30: den Bestand als OWL-Datei, um die Struktur im Auge zu
	*  behalten): doctype_out="XML;download:bestand.owl", wahlweise ";mime:application/rdf+xml"
	*  (Vorgabe application/xml). Der Browser speichert dann, statt eine Seite zu zeigen. Ohne die
	*  Option bleibt alles wie bisher. Der Name kommt aus dem Dokument, nicht vom Besucher - trotzdem
	*  nur der Dateiteil und kein Zeichen, das den Kopf aufbrechen koennte. */
	if(!is_null($kopf = $this->download_header()))
	{
		foreach($kopf as $zeile)
			header($zeile);
		return;
	}

	                        if (
	                        	(array_key_exists("HTTP_ACCEPT", $_SERVER) && stristr($_SERVER["HTTP_ACCEPT"],"application/xhtml+xml")) ||
					/* Geprueft wurde HTTP_ACCEPT, gelesen HTTP_USER_AGENT — ein Verschreiber,
					*  der jahrelang unerreichbar war, weil jeder Browser beides schickt.
					*  Sichtbar wird er erst bei einem Aufrufer MIT Accept und OHNE
					*  User-Agent: dann ist der Wert null, stristr meldet eine Deprecation,
					*  und die steht VOR dem XML — die Antwort ist nicht mehr wohlgeformt.
					*  Genau der Fall, wenn eine qPortal-Instanz die andere ruft. */
					(array_key_exists("HTTP_USER_AGENT", $_SERVER) && stristr($_SERVER["HTTP_USER_AGENT"],"W3C_Validator"))) {
					header("Content-type: application/xhtml+xml");
					header('Cache-Control: no-cache, no-store, must-revalidate');
					header('Pragma: no-cache');
					header('Expires: 0');
				} else {
					header("Content-type: text/html");
				}
}
		
}

?>
