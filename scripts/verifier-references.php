<?php
// Vérifie que chaque nom de classe App\… utilisé dans le code du back (src/ et tests/) correspond
// à un fichier PSR-4 existant, à la casse près (Windows l'ignore, Linux non). Lecture seule.
// Couvre use, new, ::, instanceof, catch, extends/implements, types et attributs ; pas les docblocks.
// Indispensable après un déplacement de classes (namespaces), en complément de lint:container et PHPUnit.
//
// Usage (racine du dépôt) : php scripts/verifier-references.php [dossier-backend]
// Code de sortie : 0 si tout est résolu, 1 sinon.
declare(strict_types=1);

$backend = rtrim(str_replace('\\', '/', $argv[1] ?? __DIR__.'/../gespof-app-backend'), '/');
require $backend.'/vendor/autoload.php';

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

final class Collecteur extends NodeVisitorAbstract
{
    /** @var list<array{string,int}> */
    public array $noms = [];

    private function ajouter(mixed $n): void
    {
        if ($n instanceof Node\Name\FullyQualified) {
            $this->noms[] = [$n->toString(), $n->getStartLine()];
        } elseif ($n instanceof Node\NullableType) {
            $this->ajouter($n->type);
        } elseif ($n instanceof Node\UnionType || $n instanceof Node\IntersectionType) {
            foreach ($n->types as $t) {
                $this->ajouter($t);
            }
        } elseif (is_array($n)) {
            foreach ($n as $x) {
                $this->ajouter($x);
            }
        }
    }

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Node\Stmt\Use_ && $node->type !== Node\Stmt\Use_::TYPE_NORMAL) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN; // use function / use const
        }
        if ($node instanceof Node\UseItem && $node->type !== Node\Stmt\Use_::TYPE_FUNCTION && $node->type !== Node\Stmt\Use_::TYPE_CONSTANT) {
            $this->noms[] = [$node->name->toString(), $node->getStartLine()];
        }
        if ($node instanceof Node\Expr\New_ || $node instanceof Node\Expr\StaticCall || $node instanceof Node\Expr\ClassConstFetch
            || $node instanceof Node\Expr\StaticPropertyFetch || $node instanceof Node\Expr\Instanceof_) {
            $this->ajouter($node->class);
        }
        if ($node instanceof Node\Stmt\Class_) {
            $this->ajouter($node->extends);
            $this->ajouter($node->implements);
        }
        if ($node instanceof Node\Stmt\Interface_) {
            $this->ajouter($node->extends);
        }
        if ($node instanceof Node\Stmt\Enum_) {
            $this->ajouter($node->implements);
        }
        if ($node instanceof Node\Param || $node instanceof Node\Stmt\Property || $node instanceof Node\Stmt\ClassConst) {
            $this->ajouter($node->type);
        }
        if ($node instanceof Node\FunctionLike) {
            $this->ajouter($node->getReturnType());
        }
        if ($node instanceof Node\Attribute) {
            $this->ajouter($node->name);
        }
        if ($node instanceof Node\Stmt\Catch_) {
            $this->ajouter($node->types);
        }
        if ($node instanceof Node\Stmt\TraitUse) {
            $this->ajouter($node->traits);
        }

        return null;
    }
}

$psr4 = ['App\\Tests\\' => $backend.'/tests/', 'App\\' => $backend.'/src/'];
$cacheDossiers = [];
$fichierExiste = static function (string $chemin) use (&$cacheDossiers): bool {
    // Casse exacte, segment par segment.
    $parties = explode('/', $chemin);
    $courant = array_shift($parties);
    foreach ($parties as $p) {
        if ($p === '') {
            continue;
        }
        if (!isset($cacheDossiers[$courant])) {
            $cacheDossiers[$courant] = is_dir($courant) ? array_flip(scandir($courant)) : [];
        }
        if (!isset($cacheDossiers[$courant][$p])) {
            return false;
        }
        $courant .= '/'.$p;
    }

    return true;
};
$resoudre = static function (string $fqcn) use ($psr4, $fichierExiste): ?bool {
    foreach ($psr4 as $prefixe => $dossier) {
        if (str_starts_with($fqcn, $prefixe)) {
            return $fichierExiste($dossier.str_replace('\\', '/', substr($fqcn, strlen($prefixe))).'.php');
        }
    }

    return null; // hors App\ : non vérifié ici
};

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$erreurs = 0;
$fichiers = 0;
$references = 0;
foreach (['src', 'tests'] as $racine) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($backend.'/'.$racine, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') {
            continue;
        }
        ++$fichiers;
        $chemin = str_replace('\\', '/', $f->getPathname());
        try {
            $ast = $parser->parse(file_get_contents($chemin));
        } catch (Throwable $e) {
            echo "ANALYSE IMPOSSIBLE {$chemin} : {$e->getMessage()}\n";
            ++$erreurs;
            continue;
        }
        $t = new NodeTraverser();
        $t->addVisitor(new NameResolver());
        $c = new Collecteur();
        $t->addVisitor($c);
        $t->traverse($ast);
        foreach ($c->noms as [$nom, $ligne]) {
            $ok = $resoudre($nom);
            if ($ok === null) {
                continue;
            }
            ++$references;
            if (!$ok) {
                ++$erreurs;
                echo "INTROUVABLE {$nom}  <- ".substr($chemin, strlen($backend) + 1).":{$ligne}\n";
            }
        }
    }
}
echo "{$fichiers} fichiers, {$references} références App\\ vérifiées, {$erreurs} erreur(s)\n";
exit($erreurs > 0 ? 1 : 0);
