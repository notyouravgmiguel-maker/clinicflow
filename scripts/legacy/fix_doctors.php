<?php
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getRealPath());
        $original = $content;
        
        $replacements = [
            "role='doctor' AND is_active=1 AND is_system=0" => "role='doctor' AND is_active=1 AND is_system=0 AND is_system=0",
            "role='doctor' AND is_system=0 ORDER BY name" => "role='doctor' AND is_system=0 ORDER BY name",
            "role = 'doctor' AND is_active = 1 AND is_system = 0" => "role = 'doctor' AND is_active = 1 AND is_system = 0 AND is_system = 0"
        ];
        
        foreach ($replacements as $search => $replace) {
            $content = str_replace($search, $replace, $content);
        }
        
        if ($content !== $original) {
            file_put_contents($file->getRealPath(), $content);
            echo "Updated: " . $file->getRealPath() . "\n";
        }
    }
}
echo "Done";
