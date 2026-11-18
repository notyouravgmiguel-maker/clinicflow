<?php
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getRealPath());
        $original = $content;
        
        $content = str_replace(
            '$_SESSION[\'role\'] !== \'admin\'',
            '($_SESSION[\'role\'] !== \'admin\' && empty($_SESSION[\'is_system\']))',
            $content
        );
        $content = str_replace(
            '$_SESSION[\'role\'] !== \'doctor\'',
            '($_SESSION[\'role\'] !== \'doctor\' && empty($_SESSION[\'is_system\']))',
            $content
        );
        $content = str_replace(
            '$_SESSION[\'role\'] !== \'staff\'',
            '($_SESSION[\'role\'] !== \'staff\' && empty($_SESSION[\'is_system\']))',
            $content
        );
        
        if ($content !== $original) {
            file_put_contents($file->getRealPath(), $content);
            echo "Updated: " . $file->getRealPath() . "\n";
        }
    }
}
echo "Done";
