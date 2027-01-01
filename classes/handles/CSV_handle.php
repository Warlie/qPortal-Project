<?php

/**  Aufstellung der functionen des XML objektes
*   
*/

class CSV_handle extends Interface_handle 
{
	//var $attribute_values = array();
	var $base_object = null;
	var $heads = array();
	var $body = array();
	private $end_of_line = "\n";
	
	private $bool_first_tag = true; 
	
	function check_format($example)
	{
		return false;
	}
	
	/**
	/*
	/* XML_OPTION_CASE_FOLDING : {0,1}
	*/
	//function set_attribute($key,$value)
	//{
	//	$this->attribute_values[$key] = $value;
	//}
	function set_object(&$obj)
	{
		$this->base_object = &$obj;
	}
	
	function parse_document($source)
	{
	               
		if( is_Object($source))
		
		$is_obj = is_subclass_of($source, 'FileHandle');
		
		else
		
		$is_obj = false;
		
		//if($is_obj)echo "ist ein object vom type FileHandle";
/*		
		var_dump(
		str_getcsv(
    $source, ";",,"\n"));
*/		

    	
		$this->base_object->MIME[$this->base_object->idx]['name'] = 'xml';
		$this->base_object->MIME[$this->base_object->idx]['version'] = '1.0';
		$this->base_object->MIME[$this->base_object->idx]['encoding'] = 'ISO-8859-1';
		//var_dump($this->base_object->special);

		//looks up for line restriction
		if(false !== $pos_in = strrpos($this->base_object->TYPE[$this->base_object->idx],'line_end'))
		{
		$pos_in = explode('\'', $this->base_object->TYPE[$this->base_object->idx], $pos_in);
		$this->end_of_line = $pos_in[1];
		}
		
		$end_of_line =  $this->base_object->TYPE[$this->base_object->idx] . ' ';

			$this->base_object->tag_open($this, 'CSV',array('xmlns'=>'http://www.csv.de/csv') );
			$this->base_object->cdata($this, '');

			if(!$is_obj)
			{
				
				$allRows = explode($this->end_of_line,$source); //Delimiter falsch

				$delimiter = $this->parse_Head($allRows[0]);
				for($i = 1;$i < count($allRows);$i++)
				{
					
					$this->parse_body($allRows[$i],$delimiter,$i);
				}
			}
			else
			{
				
				//erstes setzen
				if(!$this->base_object->PARAMETER[$this->base_object->idx]['LOADED_RECORDS'])$this->base_object->PARAMETER['LOADED_RECORDS'] = 0;
				if($this->base_object->PARAMETER[$this->base_object->idx]['MODUS'])$modus = $this->base_object->PARAMETER[$this->base_object->idx]['MODUS'];
				if($this->base_object->PARAMETER[$this->base_object->idx]['LOADED_RECORDS'] == 0 )
				{
				if(!$source->toPos(0))echo 'Error on reseting pointer in "CSV_handle" in line 61!';
				$i = 1;
				$limit = 150;
				$delimiter = $this->parse_Head($source->get_line());
				
				}
				else
				{
					
					$this->heads = $this->base_object->PARAMETER[$this->base_object->idx]['HEADS'];
						//foreach ($this->heads as $key => $value) {
						//		echo $key . ' ' . $value . "\n";

                                                //    }
					
					$delimiter = $this->base_object->PARAMETER[$this->base_object->idx]['DELIMITER'];
					$i = $this->base_object->PARAMETER[$this->base_object->idx]['LOADED_RECORDS'];
					
					$limit =  $i + 150;
					//if(!$source->eof())echo "offen" . $i . ":" . $limit . ' ' ;
					
					//echo $source->get_line();
					
				}
				
				
				while(!$source->eof() && $i < $limit)
				{
					//echo 'booh' . $i . ' ';
					$this->parse_body($source->get_line(),$delimiter,$i++);
				}
					//if($source->eof())echo "geschlossen" . $limit . ' ' ;
				//halfloaded
				if(!$source->eof())
				{
					$this->attribute_values['LOADED_RECORDS'] = $i;
					$this->attribute_values['HEADS'] = $this->heads;
					//$this->attribute_values['MODUS'] == 'SPLIT';
					$this->attribute_values['FILE'] = &$source;
					$this->attribute_values['DELIMITER'] = $delimiter;
					//$this->attribute_values['MODUS3'] = 'booh';
					//echo $modus;
					//$source->close_File();
					
					
				}
				else
				{
					//$this->attribute_values['MODUS'] = $this->base_object->PARAMETER[$this->base_object->idx]['MODUS'];
					$this->attribute_values['LOADED_RECORDS'] = -1;
					$source->close_File();
				}
			}
			
			
			
			
			
			//alle spaltennamen
		//	$this->heads = explode(";",$allRows[0]); 

	}
	
	/* CSV hat keinen Kopf; angenommen wird Latin-1 (siehe MIME oben). Umgewandelt wird
	*  hier an der Quelle - der Baum bekommt nur UTF-8. */
	private function to_utf8($bytes){return mb_convert_encoding((string) $bytes, 'UTF-8', 'ISO-8859-1');}

	function parse_Head($line)
	{
		$line = $this->to_utf8($line);
		$delimiter = '';
		if(!(false === strpos($line, ',')))$delimiter = ',';
		if(!(false === strpos($line, ';')))$delimiter = ';';
		if(!(false === strpos($line, '|')))$delimiter = '|';
		//if(!(false === strpos($line, '	')))$delimiter = '	';

		/* ⚠ Kopfzeile ohne Trenner: eine einspaltige Datei, eine leere erste Zeile
		*  oder ein anderer Trenner als die drei oben. Vorher blieb $delimiter leer
		*  und explode('') war unter PHP 5 noch ein leeres Ergebnis, seit PHP 8 ein
		*  ValueError - der Endpunkt starb an der Kopfzeile. Eine Datei mit genau
		*  einer Spalte ist aber gueltiges CSV: dann ist die ganze Zeile die eine
		*  Spalte, und der Trenner bleibt leer, weil es nichts zu trennen gibt. */
		if('' === $delimiter)
		{
			global $logger_class;

			if($logger_class)
				$logger_class->setAssert('CSV parse_Head: kein Trenner in der Kopfzeile,'
					. ' die Zeile gilt als EINE Spalte (CSV_handle:parse_Head)', 3);

			$this->heads = ['' === trim($line) ? '' : $line];

			return $delimiter;
		}

		$this->heads = explode($delimiter,$line);
		return $delimiter;
	}
	
	function parse_body($line,$delimiter,$i)
	{
				$line = $this->to_utf8($line);
//echo $line . ' ' . $this->base_object->idx . "\n";
				if(trim($line)<>'')
				{
				$this->base_object->tag_open($this, 'ROW',array('NUM'=>$i) );

				/* ⚠ Derselbe Fall wie in parse_Head: ohne Trenner ist die Zeile EINE
				*  Spalte. explode('') waere seit PHP 8 ein ValueError, und der traefe
				*  hier jede Datenzeile, nicht nur den Kopf. */
				$cur_row = ('' === $delimiter) ? [$line] : explode($delimiter,$line);
				
							for($j = 0;$j<count($cur_row);$j++)
							{
								//echo $this->attribute_values['STORE'];
								if($this->attribute_values['STORE'] == 'GENERIC')
								{
								
								//$this->base_object->tag_open($this, 'FIELD',array('NAME'=>$this->heads[$j]) );
								$this->base_object->tag_open2($this, 'COLUMN', array('NAME'=>trim($this->heads[$j]), 'NUM'=>$j) );
								$this->base_object->cdata2($this, $cur_row[$j] );
								//echo $cur_row[$j];
								$this->base_object->tag_close2($this, $this->heads[$j]);
								}
								else
								{
									//echo $this->heads[$j] . ' ' . $cur_row[$j] . "\n";
								$this->base_object->tag_open($this, 'COLUMN', array('NAME'=>trim($this->heads[$j]), 'NUM'=>($j + 1)) );
								$this->base_object->cdata($this, $cur_row[$j] );
								//echo $cur_row[$j];
								$this->base_object->tag_close($this, $this->heads[$j]);
								}
							}
							
				$this->base_object->tag_close($this, 'ROW');
				}

	}
	
	function convert_to_XML( $String , $format)
        {
                
		
		if($format == '') $format = $this->MIME[$this->idx]['encoding'];
                
                $tmp;
                switch( strtoupper($format) )
                {

                case 'UTF-8':
                       return utf8_encode($String);
                       

                                
                        break;
                case 'ISO-8859-1':
                      //echo $String ."<p>\n";
                       return $String;
                        break;
                default:
                
                }

   
                return $tmp;
   
        }
	
        function extract_Columns($row)
        {
        	$res = array();
        	for($i = 0; $i < $row->index_max(); $i++ )
        		{
        			$next = $row->getRefnext($i, true);
        			$name = $next->get_ns_attribute('http://www.csv.de/csv#NAME');
        			$value = $next->getdata();
        			//auch leere und '0'-Werte behalten, sonst kippt die Spalte aus dem Header
        			if($name)
        				$res[$name] = (false === $value || is_null($value)) ? '' : $value;
        			unset($next);
        		}
        		
        	return $res;
        }
        
        function write_Column_Values($header, $column)
        {
        	$res = array();
        	foreach ($header as $name)$res[] = $column[$name] ?? '';
        	return $res;
        }

	//Aliasnamen -> Unicode-Codepoint; case-insensitiv, da der Core Parameter-Values uppercased
	private $delimiter_alias = array(
		'TAB' => 9, 'NL' => 10, 'CR' => 13, 'SPACE' => 32,
		'COMMA' => 44, 'SEMICOLON' => 59, 'PIPE' => 124,
		'FS' => 28, 'GS' => 29, 'RS' => 30, 'US' => 31
	);

	/** Trenner-Spezifikation auflösen: Dezimal-Codepoint ("9"), Hex ("x1f"),
	*   Aliasname ("tab") oder Literalzeichen ("|"); Default ';'
	*/
	function resolve_delimiter($spec)
	{
		if(is_null($spec) || '' === ($spec = trim($spec)))return ';';
		if(preg_match('/^[0-9]+$/', $spec))return mb_chr((int)$spec, 'UTF-8');
		if(preg_match('/^x([0-9a-fA-F]+)$/', $spec, $hit))return mb_chr(hexdec($hit[1]), 'UTF-8');
		if(isset($this->delimiter_alias[strtoupper($spec)]))
			return mb_chr($this->delimiter_alias[strtoupper($spec)], 'UTF-8');
		return $spec;
	}

	/** Trenner für die Ausgabe ermitteln: SPECIAL-Parameter DELIMITER oder
	*   Option im Descriptor-String, z.B. doctype_out="CSV;delimiter:9"
	*/
	function get_output_delimiter()
	{
		if(isset($this->attribute_values['DELIMITER']))
			return $this->resolve_delimiter($this->attribute_values['DELIMITER']);

		$parts = explode(';', $this->base_object->TYPE[$this->base_object->idx] ?? '');
		for($i = 1;$i < count($parts);$i++)
		{
			$pair = explode(':', $parts[$i], 2);
			if(count($pair) == 2 && 'DELIMITER' == strtoupper(trim($pair[0])))
				return $this->resolve_delimiter($pair[1]);
		}
		return ';';
	}

	/** RFC-4180-Quoting: Werte mit Trenner, Anführungszeichen oder Zeilenumbruch
	*   in doppelte Anführungszeichen setzen, innere Anführungszeichen verdoppeln
	*/
	function escape_Column_Values($values, $delimiter)
	{
		foreach($values as $key => $value)
			if(false !== strpbrk((string)$value, $delimiter . "\"\n\r"))
				$values[$key] = '"' . str_replace('"', '""', $value) . '"';
		return $values;
	}

	function save_back($format,$send_header = false)
	{

		$delimiter = $this->get_output_delimiter();

                 $this->base_object->set_first_node();

		$this->base_object->complete_list(true);
		$this->base_object->cloneResult(true);
		if(! $this->base_object->xpath("ROW")  )return "";
		$this->base_object->cloneResult(false);

		$result = $this->base_object->get_xpath_Result();


		$header = array_keys($this->extract_Columns($result[0]));
		$res = implode($delimiter, $this->escape_Column_Values($header, $delimiter)) . "\n";
		foreach ($result as $row)
		{
			$res .= implode($delimiter,
				$this->escape_Column_Values(
					$this->write_Column_Values($header, $this->extract_Columns($row))
					,$delimiter)
				) . "\n";
		}

		return $res;


	}
	
	function save_stream_back(&$stream,$format, $send_header = false)
	{
		
      switch ($format)
      {
      case 'HTML': $arg = 'ISO-8859-5';
      break;
      case 'UTF-8': $arg = 'UTF-8';
      }


 
      				$inter_counter = 0;
                                $deep[$this->base_object->idx]=0;
                                
                                $end = false;

                                $reset=true;
                              $this->base_object->set_first_node();

                              //fputs ($fp, "\n<ul>\n");


                                while(!$end){

                                //schaltet den pointer zurück, wenn ein neuer knoten betreten wird
                                if($reset)$this->base_object->reset_pointer();

                                //testet, ob es weitere knoten gibt
                                if($this->base_object->index_child()>0){

                                        //schreibt die eingabe
                                       if(-1 == $this->base_object->show_pointer()){

                                                                       //Knotenname und attribute f�r den Wurzelknoten
					       			       $res .=  '<' .  $this->base_object->cur_node() . $this->base_object->all_attrib_axo($format) . '>';
								       
                                                                       //gibt den ersten datenknoten aus
								       $res .=  trim($this->base_object->setcdata_tag($this->convert_to_XML($this->base_object->show_cur_data(0),$format),$this->base_object->show_curtag_cdata()));
                                                                       $reset = true;
								       //geht in den ersten Kindsknoten
                                                                       $this->base_object->child_node(0);

                                                                       //
                                                                       $deep[$this->base_object->idx]++;
                                                                        }elseif((($this->base_object->index_child()-1) > $this->base_object->show_pointer()) ){
                                                                       
									$res .=  trim($this->base_object->setcdata_tag(
								       						$this->convert_to_XML(
															$this->base_object->show_cur_data($this->base_object->show_pointer()+1,$format)
															,$format)
														,$this->base_object->show_curtag_cdata()
														));
                                                                       $reset = true;
                                                                       $check = $this->base_object->child_node($this->base_object->show_pointer() + 1);
                                                                       $deep[$this->base_object->idx]++;
                                                                                if(!$check){
                                                                                echo 'geht nicht weiter';
                                                                                }

                                                                        }else{

                                                                        $res .=  trim($this->base_object->setcdata_tag($this->convert_to_XML($this->base_object->show_cur_data($this->base_object->show_pointer()+1) ,$format),$this->base_object->show_curtag_cdata()));
									
                                                                        $res .=  '</' .  $this->base_object->cur_node() . '>';

                                                                        $end = !$this->base_object->parent_node();

                                                                        $deep[$this->base_object->idx]--;
                                                                        $reset = false;
                                                                        }
                                        }else{

                                                                        if(-1 == $this->base_object->show_pointer()){
										
										if($inter_counter == 0 )$this->heads[count($this->heads)] = $this->base_object->cur_node();
										
										$this->body[$this->base_object->cur_node()][$inter_counter] = 
												trim($this->convert_to_XML(
													$this->base_object->show_cur_data() 
													,$format
													));
												
												
                                                                        $res .=  '<' .  $this->base_object->cur_node() . $this->base_object->all_attrib_axo($format) ;}
                                                                                if( '' <>( $this->base_object->show_cur_data($this->base_object->show_pointer()+1)) )
                                                                                {
                                                                                $res .=  '>' . $this->base_object->setcdata_tag($this->convert_to_XML($this->base_object->show_cur_data($this->base_object->show_pointer()+1) ,$format),$this->base_object->show_curtag_cdata());
                                                                                $res .=  '</' .  $this->base_object->cur_node() . ' >';   // str_repeat (" ", 2*$deep[$this->idx])
                                                                                }
                                                                                else
                                                                                $res .=  '/>';

                                                                        $end = !$this->base_object->parent_node();
                                                                        $deep[$this->base_object->idx]--;
                                                                        $reset = false;
                                                                        //echo 'hallo';

                                        }

                                if( $deep[$this->base_object->idx] == 0 ) $inter_counter++;
				
                                }
				
				        if(is_Null($this->base_object->PARAMETER[$this->base_object->idx]['HEAD_OFF']) || !$this->base_object->PARAMETER[$this->base_object->idx]['HEAD_OFF'])
					{
					$res = implode($this->heads,";") . "\n";
					}
					else
					{
					$res = '';
					}
					for($x = 0;$x < $inter_counter;$x++)
					{
						for($y = 0;$y < count($this->heads);$y++)
						{
							$res .= $this->body[ $this->heads[$y] ][$x];
							if($y < (count($this->heads)-1))
							$res .= ';';
							else
							$res .= "\n";
						}
					}
				
					
				$stream->write_file($res) ;
				return true;
				
	}
		
function send_header()
{

					header("Content-type: text/csv; charset=iso-8859-1");

}

}



?>
