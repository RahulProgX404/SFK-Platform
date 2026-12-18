<?php

/*
 * Rules of AGENTS.md that a test can hold, so no session has to remember them.
 */

it('never names the old product: 旧システム in the UI, "legacy system" in English (user rule)', function () {
    $word = 'kin'.'tone';
    $roots = ['app', 'modules', 'config', 'routes', 'database', 'lang', 'stubs', 'docs', 'tests', 'public/offline.html', 'public/sfk-sw.js',
        'AGENTS.md', 'CLAUDE.md', 'README.md', '../ARCHITECTURE.md', '../README.md', '../CLAUDE.md'];
    $found = [];
    foreach ($roots as $root) {
        $path = base_path($root);
        $files = is_dir($path)
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))
            : (is_file($path) ? [new SplFileInfo($path)] : []);
        foreach ($files as $file) {
            if ($file->isFile() && preg_match('/\.(php|md|js|css|json|html|txt)$/', $file->getFilename())
                && stripos((string) file_get_contents($file->getPathname()), $word) !== false) {
                $found[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }
    }

    expect($found)->toBe([]);
});

it('writes no inline event handler or javascript: link in a view (the CSP runs only nonced scripts)', function () {
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('modules'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php') && ! str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'Tests'.DIRECTORY_SEPARATOR)
            && preg_match('/\son[a-z]+="|javascript:/i', (string) file_get_contents($file->getPathname()))) {
            $found[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($found)->toBe([]);
});

it('keeps the rules file short enough to be read in full', function () {
    expect(count(file(base_path('AGENTS.md'))))->toBeLessThan(150)
        ->and(trim((string) file_get_contents(base_path('CLAUDE.md'))))->toBe('@AGENTS.md');

    // the repository root (not mounted in the Docker test container) points to the same file
    if (is_file(base_path('../CLAUDE.md'))) {
        expect(trim((string) file_get_contents(base_path('../CLAUDE.md'))))->toBe('@sfk-platform/AGENTS.md');
    }
});
