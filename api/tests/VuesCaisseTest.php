<?php

namespace App\Tests;

use App\Service\Completude;
use PHPUnit\Framework\TestCase;

/**
 * La vue annuaire.fiche_credit, lue par l'appli caisse, répète le fragment SQL de la complétude : il doit rester identique
 * à celui de l'API, sinon une fiche « complète » pour la caisse ne le serait plus pour l'écran des membres.
 */
class VuesCaisseTest extends TestCase
{
    public function testLaVueRepeteLaCompletudeDeLApi(): void
    {
        $net = fn (string $s) => preg_replace('/\s+/', ' ', $s);
        foreach (['/../../sql/01_schema.sql', '/../../sql/migrations/2026-12-22-vues-caisse.sql'] as $fichier) {
            $this->assertStringContainsString($net(Completude::LATERALE), $net(file_get_contents(__DIR__.$fichier)), $fichier);
        }
    }
}
