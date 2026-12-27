<?php

namespace App\Controller;

use App\Security\DroitsMembres;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Traçabilité d'une personne : ce qu'elle a fait dans l'annuaire (fiches, adhésions et paiements qu'elle a créés ou modifiés)
 * et ce qui concerne sa fiche (qui l'a créée, modifiée, qui a saisi ses adhésions et ses paiements). Administration seulement.
 *   GET /api/personnes/{id}/activite?limite=20   (sans `limite` : tout)
 *   → { evenements: [{ app: 'membres', le, sens: 'par'|'sur', libelle, autre: { id, nom }|null }], reste: bool }
 * Du plus récent au plus ancien. `sens` = « par » : elle l'a fait (`autre` : la personne concernée) ; « sur » : cela la concerne
 * (`autre` : qui l'a fait, ou null : ligne antérieure à la traçabilité, reprise de données, ligne de commande).
 * « Modifié » n'apparaît que si la ligne a changé après sa création : seule la dernière modification est conservée en base.
 */
final class ActiviteController extends AbstractController
{
    public function __construct(private Connection $base) {}

    #[Route('/api/personnes/{id}/activite', methods: ['GET'], requirements: ['id' => '[0-9a-fA-F-]{36}'])]
    public function __invoke(string $id, Request $requete): JsonResponse
    {
        $this->denyAccessUnlessGranted(DroitsMembres::ADMIN);
        if (!Uuid::isValid($id) || !$this->base->fetchOne('select 1 from annuaire.personne where id = :i', ['i' => $id])) {
            return $this->json(['detail' => 'Fiche inconnue.'], 404);
        }
        $limite = $requete->query->has('limite') ? max(1, min(500, (int) $requete->query->get('limite'))) : null;

        // Chaque ligne donne une « création » et, si elle a changé ensuite, une « modification ».
        $modifiee = fn (string $t) => "($t.modifie_le > $t.cree_le + interval '1 minute' or $t.modifie_par is distinct from $t.cree_par)";
        $source = function (string $nature, string $table, string $detail, string $cible, string $jointures = '') use ($modifiee) {
            $t = 't';
            $creation = "select '$nature' as nature, 'cree' as acte, $t.cree_le as le, $t.cree_par as acteur, $cible as concerne, $detail as detail from $table $t $jointures";
            $modification = "select '$nature', 'modifie', $t.modifie_le, $t.modifie_par, $cible, $detail from $table $t $jointures where {$modifiee($t)}";

            return [$creation, $modification];
        };
        [$ficheC, $ficheM] = $source('fiche', 'annuaire.personne', 'null::text', 't.id');
        [$adhC, $adhM] = $source('adhesion', 'adhesion.adhesion', "o.nom || ' · ' || k.libelle", 't.membre_id',
            'join annuaire.organisation o on o.id = t.association_id join adhesion.categorie k on k.code = t.categorie');
        [$payC, $payM] = $source('paiement', 'adhesion.paiement', "to_char(t.montant, 'FM999990D00') || ' € du ' || to_char(t.date_paiement, 'DD/MM/YYYY')", 't.payeur_id');
        $tout = implode(' union all ', [$ficheC, $ficheM, $adhC, $adhM, $payC, $payM]);

        $sql = "with ev as ($tout)
            select ev.nature, ev.acte, ev.le,
                   case when ev.acteur = :p then 'par' else 'sur' end as sens,
                   ev.detail,
                   case when ev.acteur = :p then ev.concerne else ev.acteur end as autre
            from ev where ev.le is not null and (ev.acteur = :p or ev.concerne = :p)";
        $sql = "select e.*, case when a.id is null then null else concat_ws(' ', a.prenom, a.nom) end as autre_nom
                from ($sql) e left join annuaire.personne a on a.id = e.autre
                order by e.le desc".($limite === null ? '' : ' limit :n');
        $params = ['p' => $id];
        if ($limite !== null) {
            $params['n'] = $limite + 1;
        }
        $lignes = $this->base->fetchAllAssociative($sql, $params);
        $reste = $limite !== null && count($lignes) > $limite;
        $lignes = array_slice($lignes, 0, $limite);

        return $this->json(['evenements' => array_map(fn (array $l) => [
            'app' => 'membres',
            'le' => $l['le'],
            'sens' => $l['sens'],
            'libelle' => $this->libelle($l['nature'], $l['acte'], $l['detail']),
            'autre' => $l['autre'] !== null && $l['autre_nom'] !== null ? ['id' => $l['autre'], 'nom' => $l['autre_nom']] : null,
        ], $lignes), 'reste' => $reste]);
    }

    private function libelle(string $nature, string $acte, ?string $detail): string
    {
        $fait = $acte === 'cree' ? ['fiche' => 'Fiche créée', 'adhesion' => 'Adhésion créée', 'paiement' => 'Paiement saisi']
            : ['fiche' => 'Fiche modifiée', 'adhesion' => 'Adhésion modifiée', 'paiement' => 'Paiement modifié'];

        return $fait[$nature].($detail !== null ? ' : '.$detail : '');
    }
}
