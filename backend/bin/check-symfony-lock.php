<?php

declare(strict_types=1);

/*
 * composer.lock の Symfony 本体の部品が、composer.json の extra.symfony.require（例：8.1.*）と
 * 同じマイナーバージョンにそろっているかを確かめる。
 *
 * Flex はこの指定で間接依存も含めて Symfony のバージョンを固定するが、Dependabot は Flex を使わずに
 * 依存を解決するため、dev-tools などの更新のついでに間接依存だけ 8.2 へ上がることがある。
 * dependabot.yml の ignore はグループ更新中の間接依存を止められなかったので、lock の中身で検出する。
 *
 * 本体の部品かどうかはメジャーバージョンで見分ける。polyfill（1.x）・contracts（3.x）・flex（2.x）は
 * 本体と別のバージョン体系なので対象外になり、名前を並べて管理しなくて済む。
 */

$root = dirname(__DIR__);

/**
 * @return array<mixed>
 */
function readJson(string $path): array
{
    $contents = file_get_contents($path);
    if (false === $contents) {
        fwrite(STDERR, sprintf("%s を読めませんでした。\n", $path));
        exit(2);
    }

    $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        fwrite(STDERR, sprintf("%s の形式が想定と異なります。\n", $path));
        exit(2);
    }

    return $data;
}

$composer = readJson($root.'/composer.json');
$require = $composer['extra']['symfony']['require'] ?? null;
if (!is_string($require) || 1 !== preg_match('/^(\d+)\.(\d+)\.\*$/', $require, $m)) {
    fwrite(STDERR, "composer.json の extra.symfony.require が「8.1.*」の形式ではありません。\n");
    exit(2);
}
[$requiredMajor, $requiredMinor] = [(int) $m[1], (int) $m[2]];

$lock = readJson($root.'/composer.lock');
$mismatches = [];
foreach (['packages', 'packages-dev'] as $section) {
    $packages = $lock[$section] ?? [];
    if (!is_array($packages)) {
        continue;
    }
    foreach ($packages as $package) {
        if (!is_array($package) || !is_string($package['name'] ?? null) || !is_string($package['version'] ?? null)) {
            continue;
        }
        $name = $package['name'];
        $version = $package['version'];
        if (!str_starts_with($name, 'symfony/') || 1 !== preg_match('/^v?(\d+)\.(\d+)\./', $version, $v)) {
            continue;
        }
        if ((int) $v[1] === $requiredMajor && (int) $v[2] !== $requiredMinor) {
            $mismatches[] = sprintf('  %s %s（%s）', $name, $version, $section);
        }
    }
}

if ([] !== $mismatches) {
    fwrite(STDERR, sprintf(
        "Symfony 本体の部品が extra.symfony.require（%s）と異なるバージョンになっています。\n%s\n"
        ."Flex が有効な環境（docker compose exec php composer update <パッケージ> -W）で lock を作り直してください。\n",
        $require,
        implode("\n", $mismatches),
    ));
    exit(1);
}

echo sprintf("Symfony 本体の部品はすべて %s にそろっています。\n", $require);
