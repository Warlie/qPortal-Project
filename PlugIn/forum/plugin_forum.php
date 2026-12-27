<?PHP
/*@
   Forum - Kommentare und Stimmen zu einer Ontologie, ueber den Intern-Kanal.

   Ein Wert-Plugin wie DbCheck: keine Oberklasse, jeder Griff gibt einen
   JSON-Text zurueck. Erste Fassung (STW, 2026-12-27): das Forum uebergibt den
   Inhalt einer Ontologie zusammen mit den Kommentaren, die dazu gemacht wurden.
   Wer teilnimmt, gibt einen weiteren Kommentar ab oder stimmt ab.

   Das Thema eines Fadens ist eine Ontologie-URI aus dem Verzeichnis
   tbl_surface_doc_overview - dieselbe Liste, aus der ?i=__system&modus=ONTOLOGY
   liefert. Kommentare und Stimmen stehen AUSSERHALB des OWL in eigenen
   Tabellen (qp_forum_post, qp_forum_vote): das OWL sagt, was gilt, das Forum,
   wie es dazu kam.

   Jeder Kommentar merkt sich den sha256 der Datei, wie sie beim Schreiben war.
   Stimmt er nicht mehr, sprach der Kommentar ueber einen aelteren Stand
   ("current": false) - er ist nicht falsch, nur alt (Hash mit URI, STW).

title:: Forum
creator:: Stefan Wegerhoff, Claude

tricky::
   ⚠ Wer schreibt, sagt es selbst: author und role sind Argumente, nicht aus
   dem Schluessel gelesen. Erste Fassung - die Rollen vergibt Claude seinen
   Agenten.

   ⚠ Ausgeliefert wird nur eine Datei, die im Verzeichnis steht und innerhalb
   der Installation liegt - dieselbe, die ?i=__system ohnehin herausgibt.

   ⚠ Die Tabellen legt das Plugin beim ersten Gebrauch selbst an
   (CREATE TABLE IF NOT EXISTS).
@*/
class Forum
{
	private $db;
	private $tabellen = false;

	function __construct(/* System.Database */ &$db)
	{
		$this->db = &$db;
	}

	/*@
	function::
	   Alle Ontologien, zu denen es Kommentare gibt, mit Zahl der Beitraege.

	delivers:: <http://www.w3.org/2001/XMLSchema#string>
	   JSON-Text, Liste von {"uri","label","posts","last"} nach letztem Beitrag
	   sortiert, neueste zuerst. false bei einem Fehler.
	@*/
	public function topics()
	{
		if(!$this->bereit()) return false;

		$z = $this->query('SELECT p.topic_uri AS uri, MAX(d.txt_doc_label) AS label, COUNT(*) AS posts,'
			. ' MAX(p.created) AS last FROM qp_forum_post p LEFT JOIN tbl_surface_doc_overview d'
			. ' ON d.txt_doc_URI = p.topic_uri GROUP BY p.topic_uri ORDER BY last DESC',
			['uri', 'label', 'posts', 'last']);

		if(false === $z) return false;
		foreach($z as &$r) $r['posts'] = intval($r['posts']);
		return $this->json($z);
	}

	/*@
	function::
	   Ein Faden: die Ontologie (Inhalt und Hash) mit allen Kommentaren und
	   ihren Stimmen.

	param:: uri = die Ontologie-URI, genau wie im Verzeichnis (Intern-Ast ontologies)
	param:: content = "no" (oder "0") laesst den Inhalt der Datei weg (Vorgabe: mit)

	delivers:: <http://www.w3.org/2001/XMLSchema#string>
	   JSON-Text {"uri","label","comment","file","hash","content","posts":[{"id",
	   "parent","author","role","text","created","current","up","down"}]}.
	   false, wenn die URI nicht im Verzeichnis steht.
	@*/
	public function topic($uri, $content = '1')
	{
		if(!$this->bereit() || false === ($d = $this->dokument($uri))) return false;

		$posts = $this->query('SELECT p.id, p.parent_id, p.author, p.role, p.body, p.doc_hash, p.created,'
			. ' COALESCE(SUM(v.value > 0), 0) AS up, COALESCE(SUM(v.value < 0), 0) AS down'
			. ' FROM qp_forum_post p LEFT JOIN qp_forum_vote v ON v.post_id = p.id'
			. " WHERE p.topic_uri = '" . $this->db->escape($uri) . "'"
			. ' GROUP BY p.id ORDER BY p.id',
			['id', 'parent_id', 'author', 'role', 'body', 'doc_hash', 'created', 'up', 'down']);

		if(false === $posts) return false;

		$liste = [];
		foreach($posts as $p)
			$liste[] = [
				'id'      => intval($p['id']),
				'parent'  => is_null($p['parent_id']) ? null : intval($p['parent_id']),
				'author'  => $p['author'],
				'role'    => $p['role'],
				'text'    => $p['body'],
				'created' => $p['created'],
				'current' => ($p['doc_hash'] === $d['hash']),
				'up'      => intval($p['up']),
				'down'    => intval($p['down']),
			];

		$aus = [
			'uri'     => $uri,
			'label'   => $d['label'],
			'comment' => $d['comment'],
			'file'    => $d['file'],
			'hash'    => $d['hash'],
		];
		/* ⚠ Ein Remote-Wert "0" kommt LEER an (Bestand, gemessen 2026-12-01) - die
		*  Vorgabe im Dokument ist "1", leer kann also nur aus "0" stammen. */
		if(!in_array(strtolower(trim(strval($content))), ['0', '', 'no', 'false'], true))
			$aus['content'] = $d['content'];
		$aus['posts'] = $liste;

		return $this->json($aus);
	}

	/*@
	function::
	   Einen Kommentar zu einer Ontologie abgeben, auf Wunsch als Antwort auf
	   einen anderen.

	param:: uri = die Ontologie-URI, genau wie im Verzeichnis
	param:: author = wer schreibt (ein Name, hoechstens 64 Zeichen)
	param:: role = in welcher Rolle (etwa reader, critic, simplifier)
	param:: text = der Kommentar
	param:: parent = id des Kommentars, auf den geantwortet wird (leer: keiner)

	delivers:: <http://www.w3.org/2001/XMLSchema#string>
	   JSON-Text {"id","hash"} des neuen Kommentars. false, wenn die URI nicht
	   im Verzeichnis steht, author oder text fehlen oder parent nicht zum
	   selben Faden gehoert.
	@*/
	public function comment($uri, $author, $role, $text, $parent = '')
	{
		if(!$this->bereit() || false === ($d = $this->dokument($uri))) return false;

		$author = trim(strval($author));
		$text   = trim(strval($text));
		if($author === '' || $text === '' || mb_strlen($author) > 64 || mb_strlen(strval($role)) > 64)
		{
			$this->log('Forum.comment: author/text fehlt oder zu lang', 0);
			return false;
		}

		$eltern = 'NULL';
		if(trim(strval($parent)) !== '')
		{
			$e = $this->query('SELECT p.topic_uri FROM qp_forum_post p WHERE p.id = ' . intval($parent), ['topic_uri']);
			if(!$e || $e[0]['topic_uri'] !== $uri)
			{
				$this->log('Forum.comment: parent ' . intval($parent) . ' gehoert nicht zu ' . $uri, 0);
				return false;
			}
			$eltern = intval($parent);
		}

		$r = $this->db->SQL('INSERT INTO qp_forum_post (topic_uri, parent_id, author, role, body, doc_hash) VALUES ('
			. $this->s($uri) . ', ' . $eltern . ', ' . $this->s($author) . ', ' . $this->s(strval($role)) . ', '
			. $this->s($text) . ', ' . $this->s($d['hash']) . ')');

		if(0 != $this->db->errno()) return false;

		return $this->json(['id' => intval($r['Last_ID']), 'hash' => $d['hash']]);
	}

	/*@
	function::
	   Fuer oder gegen einen Kommentar stimmen. Je Name eine Stimme je
	   Kommentar; eine neue Stimme ersetzt die alte.

	param:: post = id des Kommentars
	param:: author = wer abstimmt
	param:: value = up oder down

	delivers:: <http://www.w3.org/2001/XMLSchema#string>
	   JSON-Text {"post","up","down"} nach der Stimme. false, wenn es den
	   Kommentar nicht gibt oder value weder up noch down ist.
	@*/
	public function vote($post, $author, $value)
	{
		if(!$this->bereit()) return false;

		$post   = intval($post);
		$author = trim(strval($author));
		$wert   = ['up' => 1, 'down' => -1][strtolower(trim(strval($value)))] ?? 0;

		if($author === '' || mb_strlen($author) > 64 || $wert === 0
			|| !$this->query('SELECT p.id FROM qp_forum_post p WHERE p.id = ' . $post, ['id']))
		{
			$this->log('Forum.vote abgewiesen: post ' . $post . ', value "' . $value . '"', 0);
			return false;
		}

		$this->db->SQL('INSERT INTO qp_forum_vote (post_id, author, value) VALUES (' . $post . ', '
			. $this->s($author) . ', ' . $wert . ') ON DUPLICATE KEY UPDATE value = VALUES(value), created = NOW()');

		if(0 != $this->db->errno()) return false;

		$z = $this->query('SELECT COALESCE(SUM(v.value > 0), 0) AS up, COALESCE(SUM(v.value < 0), 0) AS down'
			. ' FROM qp_forum_vote v WHERE v.post_id = ' . $post, ['up', 'down']);

		return $z ? $this->json(['post' => $post, 'up' => intval($z[0]['up']), 'down' => intval($z[0]['down'])]) : false;
	}

	/* --- intern --------------------------------------------------------- */

	/* Verzeichniseintrag + Datei. Nur, was im Verzeichnis steht und innerhalb
	*  der Installation liegt; '@system' und Aehnliches hat keine Datei. */
	private function dokument($uri)
	{
		$z = $this->query('SELECT d.txt_doc_URL, d.txt_doc_label, d.txt_doc_comment FROM tbl_surface_doc_overview d'
			. " WHERE d.txt_doc_URI = '" . $this->db->escape(strval($uri)) . "'",
			['txt_doc_URL', 'txt_doc_label', 'txt_doc_comment']);

		if(!$z)
		{
			$this->log('Forum: URI nicht im Verzeichnis: "' . $uri . '"', 0);
			return false;
		}

		$datei  = $z[0]['txt_doc_URL'];
		$inhalt = null;
		$hash   = null;
		$echt   = is_file($datei) ? realpath($datei) : false;
		$wurzel = realpath(defined('ROOT_DIR') ? ROOT_DIR : '.');

		if($echt !== false && $wurzel !== false && strpos($echt, rtrim($wurzel, '/') . '/') === 0)
		{
			$inhalt = file_get_contents($echt);
			$hash   = hash('sha256', $inhalt);
			if(!mb_check_encoding($inhalt, 'UTF-8')) $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'ISO-8859-1');
		}

		return ['file' => $datei, 'label' => $z[0]['txt_doc_label'], 'comment' => $z[0]['txt_doc_comment'],
			'content' => $inhalt, 'hash' => $hash];
	}

	private function bereit()
	{
		if($this->tabellen) return true;

		$this->db->SQL('CREATE TABLE IF NOT EXISTS qp_forum_post ('
			. ' id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,'
			. ' topic_uri VARCHAR(255) NOT NULL,'
			. ' parent_id INT NULL,'
			. ' author VARCHAR(64) NOT NULL,'
			. " role VARCHAR(64) NOT NULL DEFAULT '',"
			. ' body TEXT NOT NULL,'
			. ' doc_hash CHAR(64) NULL,'
			. ' created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,'
			. ' KEY topic (topic_uri)'
			. ') DEFAULT CHARSET=utf8mb4');
		if(0 != $this->db->errno()) return false;

		$this->db->SQL('CREATE TABLE IF NOT EXISTS qp_forum_vote ('
			. ' post_id INT NOT NULL,'
			. ' author VARCHAR(64) NOT NULL,'
			. ' value TINYINT NOT NULL,'
			. ' created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,'
			. ' PRIMARY KEY (post_id, author)'
			. ') DEFAULT CHARSET=utf8mb4');
		if(0 != $this->db->errno()) return false;

		return $this->tabellen = true;
	}

	private function s($wert)
	{
		return "'" . $this->db->escape(strval($wert)) . "'";
	}

	/* Wie DbCheck::query - ueber System.Database::SQL(), errno() vor dem Lesen. */
	private function query($sql, $spalten)
	{
		try
		{
			$this->db->SQL($sql);
			if(0 != $this->db->errno())
			{
				$this->log('Forum: Anweisung gescheitert: ' . $sql, 0);
				return false;
			}

			$zeilen = [];
			for($i = 0, $n = $this->db->sEffectNum(); $i < $n; $i++)
			{
				$z = [];
				foreach($spalten as $s)
					$z[$s] = $this->db->sResult($i, 'x.' . $s);
				$zeilen[] = $z;
			}
			return $zeilen;
		}
		catch(Throwable $e)
		{
			$this->log('Forum: ' . $e->getMessage() . ' bei ' . $sql, 0);
			return false;
		}
	}

	private function json($wert)
	{
		return json_encode($wert, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	private function log($text, $stufe)
	{
		global $logger_class;
		if(is_object($logger_class))
			$logger_class->setAssert($text . ' (PlugIn/forum/plugin_forum.php)', $stufe);
	}
}
?>
