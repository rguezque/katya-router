<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use rguezque\Exception\FileNotFoundException;
use rguezque\Exception\NotFoundException;
use rguezque\ViewEngine;

final class ViewEngineTest extends TestCase
{
    private string $root;
    private string $templates;
    private string $adminTemplates;
    private string $assetDirectory;
    private array $files = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/katya-views-' . bin2hex(random_bytes(6));
        $this->templates = $this->root . '/templates';
        $this->adminTemplates = $this->root . '/admin';
        $this->assetDirectory = $this->root . '/assets';
        mkdir($this->templates, 0755, true);
        mkdir($this->adminTemplates, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        foreach ([$this->assetDirectory, $this->adminTemplates, $this->templates, $this->root] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testFetchRendersWithSharedAndPerViewArguments(): void
    {
        $this->write($this->templates . '/welcome.view.php', 'Hello <?= $name ?>:<?= $shared ?>');
        $views = (new ViewEngine($this->templates))
            ->addSharedArguments(['name' => 'default', 'shared' => 'shared']);

        self::assertSame('Hello Ada:shared', $views->fetch('welcome', ['name' => 'Ada']));
    }

    public function testNamespacesArgumentsEscapingAndInsert(): void
    {
        $this->write($this->adminTemplates . '/title.view.php', '<h1><?= $title ?></h1>');
        $this->write($this->templates . '/page.view.php', '<?= $heading ?>|<?= $this->e($unsafe) ?>');
        $views = new ViewEngine($this->templates, ['admin' => $this->adminTemplates]);

        self::assertSame('<h1>Panel</h1>', $views->fetch('admin::title', ['title' => 'Panel']));
        $views->addSharedArgument('heading', $views->fetch('admin::title', ['title' => 'Fragment']));
        self::assertSame('<h1>Fragment</h1>|&lt;script&gt;', $views->fetch('page', ['unsafe' => '<script>']));
        self::assertSame('', $views->e(null));

        $this->write($this->templates . '/partial.view.php', 'partial <?= $value ?>');
        ob_start();
        $views->insert('partial', ['value' => 'content']);
        $inserted = ob_get_clean();
        self::assertSame('partial content', $inserted);
    }

    public function testAddNamespaceRegistersNamespacedTemplates(): void
    {
        $this->write($this->adminTemplates . '/dashboard.view.php', 'Admin dashboard');
        $views = new ViewEngine($this->templates);

        self::assertSame('Admin dashboard', $views->addNamespace('admin', $this->adminTemplates)->fetch('admin::dashboard'));
    }

    public function testLayoutsRenderSectionsAndDefaultsWithoutLeakingBetweenFetches(): void
    {
        $this->write(
            $this->templates . '/layout.view.php',
            '<header><?= $this->yieldSection(\'header\', \'Default header\') ?></header>'
                . '<main><?= $this->yieldSection(\'content\', \'Default content\') ?></main>'
        );
        $this->write(
            $this->templates . '/page.view.php',
            '<?php $this->extends(\'layout\'); '
                . 'if ($showHeader) { $this->startSection(\'header\'); ?>Custom header'
                . '<?php $this->stopSection(); } '
                . '$this->startSection(\'content\'); ?><?= $message ?>'
                . '<?php $this->stopSection(); ?>'
        );
        $views = new ViewEngine($this->templates);

        self::assertSame(
            '<header>Custom header</header><main>First page</main>',
            $views->fetch('page', ['showHeader' => true, 'message' => 'First page'])
        );
        self::assertSame(
            '<header>Default header</header><main>Second page</main>',
            $views->fetch('page', ['showHeader' => false, 'message' => 'Second page'])
        );
    }

    public function testNestedRenderResolvesLayoutAndRestoresOuterSections(): void
    {
        $this->write(
            $this->templates . '/page.view.php',
            '<?php $this->extends(\'outer-layout\'); $this->startSection(\'content\'); ?>'
                . 'Before <?php $this->insert(\'partial\'); ?> After<?php $this->stopSection(); ?>'
        );
        $this->write($this->templates . '/outer-layout.view.php', 'OUTER[<?php $this->yieldSection(\'content\'); ?>]');
        $this->write(
            $this->templates . '/partial.view.php',
            '<?php $this->extends(\'partial-layout\'); $this->startSection(\'content\'); ?>'
                . 'Inner<?php $this->stopSection(); ?>'
        );
        $this->write($this->templates . '/partial-layout.view.php', 'INNER[<?php $this->yieldSection(\'content\'); ?>]');

        self::assertSame('OUTER[Before INNER[Inner] After]', (new ViewEngine($this->templates))->fetch('page'));
    }

    public function testUnclosedSectionsAndBuffersAreRejectedAndCleanedUp(): void
    {
        $this->write($this->templates . '/unclosed.view.php', '<?php $this->startSection(\'content\'); ?>Unclosed');
        $this->write($this->templates . '/buffer.view.php', '<?php ob_start(); ?>Unclosed');
        $this->write($this->templates . '/valid.view.php', 'Valid');
        $views = new ViewEngine($this->templates);
        $bufferLevel = ob_get_level();

        foreach (['unclosed', 'buffer'] as $template) {
            try {
                $views->fetch($template);
                self::fail('Unclosed sections and buffers must be rejected.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('unbalanced', $exception->getMessage());
            }

            self::assertSame($bufferLevel, ob_get_level());
            self::assertSame('Valid', $views->fetch('valid'));
        }
    }

    public function testSectionMethodsRejectInvalidNamesAndUnbalancedBuffers(): void
    {
        $views = new ViewEngine($this->templates);

        try {
            $views->startSection(' ');
            self::fail('Empty section names must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            $views->stopSection();
            self::fail('Stopping without an active section must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $views->startSection('content');
        ob_start();
        try {
            $views->stopSection();
            self::fail('Unbalanced section buffers must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        } finally {
            ob_end_clean();
            $views->stopSection();
        }
    }

    public function testExtendsRejectsEmptyAndCircularLayouts(): void
    {
        $views = new ViewEngine($this->templates);

        try {
            $views->extends(' ');
            self::fail('Empty layout names must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->write($this->templates . '/first.view.php', '<?php $this->extends(\'second\'); ?>');
        $this->write($this->templates . '/second.view.php', '<?php $this->extends(\'first\'); ?>');

        $this->expectException(InvalidArgumentException::class);
        $views->fetch('first');
    }

    public function testArgumentCollectionsAndNamespaceValidation(): void
    {
        $this->write($this->templates . '/current.view.php', '<?= $value ?>');
        $views = (new ViewEngine($this->templates))
            ->addSharedArgument(' value ', 'first')
            ->addSharedArguments(['second' => 2])
            ->setSharedArguments(['value' => 'replaced']);

        self::assertSame('replaced', $views->fetch('current'));
        $views->addSharedArguments([]);
        self::assertSame('replaced', $views->fetch('current'));
        $views->setSharedArguments([]);
        self::assertSame('provided', $views->fetch('current', ['value' => 'provided']));
        $this->write($this->templates . '/optional.view.php', '<?= $value ?? \'cleared\' ?>');
        self::assertSame('cleared', $views->fetch('optional'));

        try {
            $views->addSharedArguments(['not', 'associative']);
            self::fail('List arguments must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            $views->fetch('missing::view');
            self::fail('Unknown namespaces must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(FileNotFoundException::class);
        $views->fetch('does-not-exist');
    }

    public function testTemplateArgumentsDoNotCollideWithEngineVariables(): void
    {
        $this->write(
            $this->templates . '/arguments.view.php',
            '<?= $view ?>|<?= $data ?>|<?= $base_dir ?>|<?= $template_file ?>'
        );
        $views = new ViewEngine($this->templates);

        self::assertSame('view|data|base|file', $views->fetch('arguments', [
            'view' => 'view',
            'data' => 'data',
            'base_dir' => 'base',
            'template_file' => 'file',
        ]));
    }

    public function testTemplatesCannotEscapeTheirDirectory(): void
    {
        $outsideDirectory = $this->templates . '-private';
        mkdir($outsideDirectory);
        $outsideTemplate = $outsideDirectory . '/secret.view.php';
        $link = $this->templates . '/link.view.php';
        $this->write($outsideTemplate, 'Outside');
        $this->write($this->templates . '/safe.view.php', 'Inside');
        symlink($this->templates . '/safe.view.php', $link);
        $views = new ViewEngine($this->templates);

        try {
            self::assertSame('Inside', $views->fetch('link'));
            unlink($link);
            symlink($outsideTemplate, $link);

            foreach (['../templates-private/secret', 'link'] as $template) {
                try {
                    $views->fetch($template);
                    self::fail('Templates outside the configured directory must be rejected.');
                } catch (FileNotFoundException) {
                    self::assertTrue(true);
                }
            }
        } finally {
            unlink($link);
            unlink($outsideTemplate);
            rmdir($outsideDirectory);
        }
    }

    public function testDeletedTemplateIsNotReturnedFromCache(): void
    {
        $template = $this->templates . '/temporary.view.php';
        $this->write($template, 'Present');
        $views = new ViewEngine($this->templates);
        self::assertSame('Present', $views->fetch('temporary'));
        unlink($template);

        $this->expectException(FileNotFoundException::class);
        $views->fetch('temporary');
    }

    public function testTemplatePathCacheIsSharedByNestedRendersButClearedForNextFetch(): void
    {
        $this->write(
            $this->templates . '/page.view.php',
            '<?php $this->insert(\'partial\'); $this->insert(\'partial\'); ?>'
        );
        $this->write($this->templates . '/partial.view.php', 'partial');
        $views = new ViewEngine($this->templates);

        self::assertSame('partialpartial', $views->fetch('page'));

        unlink($this->templates . '/partial.view.php');
        $this->expectException(FileNotFoundException::class);
        $views->fetch('page');
    }

    public function testAssetBuildsVersionedRootRelativeUrlAndRejectsMissingFiles(): void
    {
        $asset = $this->assetDirectory . '/app.css';
        mkdir($this->assetDirectory);
        $this->write($asset, 'body{}');
        $oldDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = $this->root;

        try {
            $view = new ViewEngine($this->templates);
            self::assertSame(
                '/assets/app.css?theme=dark&v=' . filemtime($asset) . '#main',
                $view->asset('/assets/app.css?theme=dark#main')
            );

            $this->expectException(FileNotFoundException::class);
            $view->asset('/assets/missing.css');
        } finally {
            if ($oldDocumentRoot === null) {
                unset($_SERVER['DOCUMENT_ROOT']);
            } else {
                $_SERVER['DOCUMENT_ROOT'] = $oldDocumentRoot;
            }
        }
    }

    public function testConstructorRejectsMissingTemplateDirectories(): void
    {
        $this->expectException(NotFoundException::class);
        new ViewEngine($this->root . '/absent');
    }

    private function write(string $path, string $contents): void
    {
        file_put_contents($path, $contents);
        $this->files[] = $path;
    }
}
