-- Vues lues par l'appli caisse (notes à crédit) : voir la fin de 01_schema.sql. Rejouable.

-- ------------------------------------------------------------------ vues pour l'appli caisse (notes)
-- La caisse a besoin de savoir, pour les notes à crédit, qui est membre d'un chapitre au niveau suiveur ou plus et si
-- sa fiche est complète. Elle ne lit pas les tables (données personnelles) : elle lit ces deux vues, qui n'exposent que
-- le nom, le niveau et la complétude. La complétude est celle de api/src/Service/Completude.php (un test vérifie que
-- le fragment est identique).

create or replace view annuaire.fiche_credit as
select p.id as personne_id, p.nom, p.prenom, p.surnom,
       jsonb_array_length(completude.manquants::jsonb) = 0 as complete,
       completude.manquants::jsonb as manquants
from annuaire.personne p
left join lateral (
  select array_to_json(array_remove(array[
           case when p.prenom is null and x.profil in ('club', 'personne') then 'prenom' end,
           case when p.date_naissance is null and x.profil = 'club' then 'naissance' end,
           case when not x.tel and x.profil in ('club', 'artiste') then 'telephone' end,
           case when not x.mail then 'email' end,
           case when not x.adr and x.profil in ('club', 'structure') then 'adresse' end,
           case when p.sous_type is null and x.profil = 'structure' then 'soustype' end,
           case when not x.adh then 'adhesion' end,
           case when x.sans_cotisation then 'cotisations' end
         ], null)) as manquants,
         -- nom (toujours renseigné), e-mail, adhésion + ce que demande le profil
         3 + case x.profil when 'club' then 4 when 'structure' then 2 else 1 end + (case when x.periodique then 1 else 0 end) as total
  from (select case when p.type <> 'personne' then p.type
                    when y.club then 'club' else 'personne' end as profil, y.*
  from (select
    exists (select 1 from adhesion.adhesion a join adhesion.categorie k on k.code = a.categorie
            where a.membre_id = p.id and k.membre_club) as club,
    exists (select 1 from annuaire.contact c where c.entite_id = p.id and c.type = 'telephone') as tel,
    exists (select 1 from annuaire.contact c where c.entite_id = p.id and c.type = 'email') as mail,
    exists (select 1 from annuaire.adresse d where d.entite_id = p.id and coalesce(d.ville, d.ligne1) is not null) as adr,
    exists (select 1 from adhesion.adhesion a where a.membre_id = p.id) as adh,
    exists (select 1 from adhesion.adhesion a join adhesion.categorie k on k.code = a.categorie
            where a.membre_id = p.id and k.cotisation = 'periodique' and a.exemption is null) as periodique,
    exists (select 1 from adhesion.adhesion a join adhesion.categorie k on k.code = a.categorie
            where a.membre_id = p.id and k.cotisation = 'periodique' and a.exemption is null
              and a.periode && daterange(cast(date_trunc('month', current_date - interval '1 month') as date), cast(date_trunc('month', current_date) as date))
              and (exists (select 1 from adhesion.tarif_applicable(a.categorie, 'mensuelle', cast(date_trunc('month', current_date - interval '1 month') as date), a.association_id, p.type))
                   or exists (select 1 from adhesion.tarif_applicable(a.categorie, 'annuelle', cast(date_trunc('month', current_date - interval '1 month') as date), a.association_id, p.type)))
              and not exists (select 1 from adhesion.cotisation_etat x join adhesion.categorie xk on xk.code = x.categorie
                              where x.membre_id = p.id and xk.volet = k.volet
                                and x.periode @> cast(date_trunc('month', current_date - interval '1 month') as date)
                                and (x.adhesion_id = a.id or not x.gratuite))) as sans_cotisation
  ) y) x
) completude on true
where p.type = 'personne' and p.statut = 'actif';

-- Niveau d'adhésion en cours à un chapitre, de suiveur à full patch : la règle par défaut des notes.
create or replace view annuaire.membre_credit as
select a.membre_id as personne_id, a.association_id as chapitre_id, a.categorie
from adhesion.adhesion a
where a.categorie in ('suiveur', 'observateur', 'full_patch') and a.periode @> current_date;
