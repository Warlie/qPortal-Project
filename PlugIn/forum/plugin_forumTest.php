<?php

// PlugIn/forum/plugin_forumTest.php - die Regeln des Forums, ohne Datenbank.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/plugin_forum.php';

/** Eine Datenbank-Attrappe mit derselben Haltung wie System.Database:
 *  SQL() schreibt das Ergebnis fest, sEffectNum()/sResult() lesen es. */
class ForumFakeDb
{
    public array $sql = [];
    private array $zeilen = [];
    private int $id = 0;
    /** @var callable(string): array  liefert die Zeilen zu einer Anweisung */
    public $antwort;

    public function SQL($s)
    {
        $this->sql[] = $s;
        $this->zeilen = ($this->antwort)($s);
        if (str_starts_with($s, 'INSERT INTO qp_forum_post')) $this->id++;
        return ['Effected_rows' => 1, 'Last_ID' => $this->id];
    }
    public function errno() { return 0; }
    public function sEffectNum() { return count($this->zeilen); }
    public function sResult($i, $f) { return $this->zeilen[$i][explode('.', $f)[1]] ?? null; }
    public function escape($v) { return addslashes($v); }
}

/** @covers Forum */
class plugin_forumTest extends TestCase
{
    private ForumFakeDb $db;
    private Forum $forum;
    private string $datei;

    protected function setUp(): void
    {
        $this->datei = 'PlugIn/forum/plugin_forum.php';   // irgendeine Datei innerhalb der Installation
        $datei = $this->datei;
        $this->db = new ForumFakeDb();
        $this->db->antwort = function ($s) use ($datei) {
            if (str_contains($s, 'FROM tbl_surface_doc_overview d WHERE'))
                return str_contains($s, "'urn:da'")
                    ? [['txt_doc_URL' => $datei, 'txt_doc_label' => 'Da', 'txt_doc_comment' => '']] : [];
            if (str_contains($s, 'SELECT p.topic_uri FROM qp_forum_post p WHERE p.id = 1'))
                return [['topic_uri' => 'urn:da']];
            if (str_contains($s, 'SELECT p.id FROM qp_forum_post p WHERE p.id = 1'))
                return [['id' => '1']];
            if (str_contains($s, 'FROM qp_forum_vote v WHERE'))
                return [['up' => '1', 'down' => '0']];
            if (str_contains($s, 'FROM qp_forum_post p LEFT JOIN qp_forum_vote'))
                return [['id' => '1', 'parent_id' => null, 'author' => 'a', 'role' => 'r', 'body' => 't',
                    'doc_hash' => 'alt', 'created' => 'x', 'up' => '0', 'down' => '0']];
            return [];
        };
        $db = $this->db;
        $this->forum = new Forum($db);
    }

    public function testCommentNeedsKnownUriAuthorAndText(): void
    {
        $this->assertFalse($this->forum->comment('urn:fehlt', 'a', 'r', 'text'));
        $this->assertFalse($this->forum->comment('urn:da', '', 'r', 'text'));
        $this->assertFalse($this->forum->comment('urn:da', 'a', 'r', '   '));
        $this->assertFalse($this->forum->comment('urn:da', str_repeat('x', 65), 'r', 'text'));
    }

    public function testCommentStoresHashOfTheFile(): void
    {
        $aus = json_decode($this->forum->comment('urn:da', 'a', 'r', "it's"), true);
        $this->assertSame(1, $aus['id']);
        $this->assertSame(hash_file('sha256', $this->datei), $aus['hash']);
        $this->assertStringContainsString("'it\\'s'", end($this->db->sql));   // escaped
    }

    /** parent muss zum selben Faden gehoeren */
    public function testParentFromAnotherTopicIsRefused(): void
    {
        $this->db->antwort = (function ($alt) {
            return function ($s) use ($alt) {
                if (str_contains($s, 'SELECT p.topic_uri FROM qp_forum_post p WHERE p.id = 1'))
                    return [['topic_uri' => 'urn:anders']];
                return $alt($s);
            };
        })($this->db->antwort);
        $this->assertFalse($this->forum->comment('urn:da', 'a', 'r', 'text', '1'));
    }

    public function testVoteOnlyUpOrDownOnExistingPost(): void
    {
        $this->assertFalse($this->forum->vote(1, 'a', 'maybe'));
        $this->assertFalse($this->forum->vote(99, 'a', 'up'));
        $this->assertSame('{"post":1,"up":1,"down":0}', $this->forum->vote(1, 'a', 'UP'));
        $this->assertStringContainsString('ON DUPLICATE KEY UPDATE', $this->db->sql[count($this->db->sql) - 2]);
    }

    /** current=false: der Kommentar sprach ueber einen anderen Stand der Datei */
    public function testTopicMarksOldPostsAndCanOmitContent(): void
    {
        $voll = json_decode($this->forum->topic('urn:da'), true);
        $this->assertArrayHasKey('content', $voll);
        $this->assertFalse($voll['posts'][0]['current']);

        foreach (['no', '0', ''] as $ohne)   // "0" kommt ueber ein Remote leer an
            $this->assertArrayNotHasKey('content', json_decode($this->forum->topic('urn:da', $ohne), true));

        $this->assertFalse($this->forum->topic('urn:fehlt'));
    }
}
