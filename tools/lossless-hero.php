<?php
// CLI only. Run from wp root, passing the original PNG path relative to uploads.
if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) exit(1);
$base = realpath('wp-content/uploads');
$file = realpath($base.'/'.$argv[1]);
if (!$file || !$base || !str_starts_with($file,$base.'/') || !str_ends_with($file,'.png')) exit(1);
foreach (array_merge([$file],glob(substr($file,0,-4).'-*x*.png')) as $source) {
 $original = new Imagick($source);
 if (abs($original->getImageWidth() / $original->getImageHeight() - 4/3) > 0.001) continue;
 $copy = clone $original;
 $copy->setImageFormat('webp');
 $copy->setOption('webp:lossless','true');
 $blob = $copy->getImageBlob();
 $check = new Imagick();
 $check->readImageBlob($blob);
 if ($original->getImageWidth() !== $check->getImageWidth() || $original->getImageHeight() !== $check->getImageHeight() || 0.0 !== $original->getImageDistortion($check,Imagick::METRIC_ABSOLUTEERRORMETRIC)) throw new RuntimeException('Pixel mismatch');
 echo basename($source).' '.filesize($source).' -> '.strlen($blob).PHP_EOL;
 if (strlen($blob) >= filesize($source)) continue;
 $out = $source.'.lossless.webp';
 if (is_file($out) && file_get_contents($out)===$blob) continue;
 $tmp = tempnam(dirname($out),'hero-');
 try {
  if(file_put_contents($tmp,$blob)!==strlen($blob) || !chmod($tmp,0644) || !rename($tmp,$out)) throw new RuntimeException('Write failed');
 } finally { if(is_file($tmp)) unlink($tmp); }
}
