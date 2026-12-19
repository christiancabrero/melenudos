<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use Tests\TestCase;

final class ViewTest extends TestCase
{
    private function view(array $files): View
    {
        $dir = $this->tmpDir();
        foreach ($files as $name => $code) {
            @mkdir(dirname($dir . '/' . $name), 0777, true);
            file_put_contents($dir . '/' . $name . '.php', $code);
        }
        return new View($dir);
    }

    public function testRendersWithDataSharedAndEscaping(): void
    {
        $v = $this->view(['pages/a' => '<p><?= $this->e($x) ?> <?= $app ?></p>']);
        $v->share('app', 'Mel');
        $this->assertSame('<p>&lt;b&gt;&quot;&#039; Mel</p>', $v->render('pages/a', ['x' => '<b>"\'']));
    }

    public function testPageWrapsInLayoutOrReturnsFragment(): void
    {
        $v = $this->view([
            'pages/p' => 'CONTENIDO',
            'layouts/main' => '[<?= $title ?>|<?= $content ?>]',
        ]);
        $this->assertSame('[T|CONTENIDO]', $v->page('pages/p', ['title' => 'T'], false));
        $this->assertSame('CONTENIDO', $v->page('pages/p', ['title' => 'T'], true));
    }

    public function testPartialIncludesComponent(): void
    {
        $v = $this->view(['components/c' => 'C:<?= $n ?>', 'pages/p' => '<?= $this->partial("components/c", ["n" => 5]) ?>']);
        $this->assertSame('C:5', $v->render('pages/p'));
    }

    public function testRejectsPathTraversalAndMissing(): void
    {
        $v = $this->view([]);
        foreach (['../etc/passwd', 'pages/../../x', '/abs', 'a b'] as $bad) {
            try {
                $v->render($bad);
                $this->fail("Debía rechazar $bad");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\RuntimeException::class);
        $v->render('pages/no-existe');
    }

    public function testExceptionInTemplateCleansOutputBuffer(): void
    {
        $v = $this->view(['pages/boom' => 'antes<?php throw new \RuntimeException("x"); ?>']);
        $level = ob_get_level();
        try {
            $v->render('pages/boom');
            $this->fail();
        } catch (\RuntimeException) {
            $this->assertSame($level, ob_get_level());
        }
    }
}
