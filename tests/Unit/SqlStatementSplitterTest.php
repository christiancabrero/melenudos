<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\SqlStatementSplitter;
use Tests\TestCase;

final class SqlStatementSplitterTest extends TestCase
{
    public function testSplitsSimpleStatements(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlStatementSplitter::split("SELECT 1;\nSELECT 2;\n"));
    }

    public function testIgnoresEmptyAndCommentOnly(): void
    {
        $this->assertSame([], SqlStatementSplitter::split("-- solo comentario\n;;  ;\n/* otro */"));
    }

    public function testSemicolonsInsideStringsAndIdentifiers(): void
    {
        $sql = "INSERT INTO t VALUES ('a;b', \"c;d\", 'it''s; ok', 'esc\\'; x'); UPDATE `we;ird` SET a=1";
        $out = SqlStatementSplitter::split($sql);
        $this->assertCount(2, $out);
        $this->assertStringContainsString("'a;b'", $out[0]);
        $this->assertStringContainsString("it''s; ok", $out[0]);
        $this->assertSame('UPDATE `we;ird` SET a=1', $out[1]);
    }

    public function testStripsCommentsButNotInsideStrings(): void
    {
        $sql = "SELECT '-- no es comentario' -- sí lo es; SELECT 9\n, 2; # otro; SELECT 8\nSELECT /* x; y */ 3";
        $out = SqlStatementSplitter::split($sql);
        $this->assertCount(2, $out);
        $this->assertStringContainsString("'-- no es comentario'", $out[0]);
        $this->assertStringNotContainsString('SELECT 9', $out[0]);
        $this->assertStringNotContainsString('SELECT 8', $out[1]);
        $this->assertStringContainsString('SELECT', $out[1]);
    }

    public function testDoubleDashWithoutSpaceIsNotAComment(): void
    {
        $this->assertSame(['SELECT 5--3'], SqlStatementSplitter::split('SELECT 5--3'));
    }
}
