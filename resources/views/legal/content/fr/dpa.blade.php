<h2>1. Parties</h2>

<p>Le présent accord de sous-traitance est conclu entre :</p>

<p><strong>Client / administrateur (tenant)</strong><br>
(responsable du traitement)</p>

<p>et</p>

@include('partials.wp-legal-operator')

<p>(ci-après « WinProx », le sous-traitant)</p>

<p>
    Le présent accord est régi par le règlement (UE) 2016/679 (RGPD) et la loi belge fédérale relative à la protection des données (loi du 30 juillet 2018) ; il met en œuvre l’article 28 RGPD pour le traitement sur instruction du client.
</p>

<h2>2. Objet</h2>

<p>
    WinProx traite des données personnelles sur instruction du client dans le cadre de l’utilisation de la plateforme pour
    la gestion de sites, les signalements QR et le suivi des issues et tâches, et — si activé — le pointage
    optionnel (Time), des mesures d’unité, ESG/conformité en option et IoT Connect (événements capteurs vers le workflow).
</p>

<h2>3. Finalité du traitement</h2>

<p>Le traitement comprend :</p>

<ul>
    <li>gestion des issues et tâches.</li>
    <li>enregistrement des contrôles d’unité (OK/Pas OK via QR d’unité), s’ils sont activés sur catégorie et unité.</li>
    <li>données de mesures d’unité (champ, valeur, horodatage, unité, source, exécutant ou utilisateur optionnel).</li>
    <li>enregistrement des mesures d’unité (relevés via QR d’unité), si activées sur catégorie et unité.</li>
    <li>gestion des utilisateurs et équipes internes.</li>
    <li>gestion des exécutants (sans connexion) et affectation aux tâches.</li>
    <li>file d’attente temporaire sur l’appareil de l’exécutant jusqu’à synchronisation des actions de terrain (tâches, signalements, photos, contrôles d’unité).</li>
    <li>pointage optionnel (Time) : entrée/sortie, présence, feuille d’heures (y compris d’éventuelles minutes de pause d’équipe), liaison d’appareil, GPS optionnel à la pointe, consultation de Mes heures sur Clock Point, planning et absences (congé, récup, maladie) saisis par le client, Mon planning sur Clock Point, et consultations enregistrées de la liste d’évacuation (si activée).</li>
    <li>gestion des sites et unités.</li>
    <li>gestion des clients et de leurs adresses de chantier (Checkmate).</li>
    <li>envoi de notifications par e-mail sur instruction du client.</li>
    <li>journalisation et sécurité.</li>
    <li>enregistrement et suivi des mesures ESG/conformité (si le module est activé).</li>
    <li>traitement des événements IoT (alarmes vers signalements/tâches ; mesures vers ESG si configuré).</li>
</ul>

<h2>4. Types de données</h2>

<ul>
    <li>données d’identification (nom, adresse e-mail, numéro de téléphone le cas échéant).</li>
    <li>données de site et d’unité (adresses, détails de localisation).</li>
    <li>données de clients et d’adresses de chantier (nom du client, personne de contact, adresse, repère GPS) — Checkmate.</li>
    <li>données d’issues et de tâches (y compris photos et descriptions).</li>
    <li>données de contrôle d’unité (résultat, horodatage, unité, GPS optionnel, exécutant).</li>
    <li>données des exécutants et des personnes signalant via QR, dans la mesure collectées par le client (y compris les brouillons temporaires en attente de confirmation e-mail).</li>
    <li>données Time/Clock Point (présence, appareil lié, PIN haché le cas échéant, clé d’accès si activée (clé publique, aucune donnée biométrique), GPS optionnel à la pointe, minutes de pause sur la feuille d’heures y compris le minimum d’équipe appliqué — pas d’événement CIAO extra, planning et absences saisis par le client, audit des consultations de la liste d’évacuation).</li>
    <li>données d’accès et de session.</li>
    <li>métadonnées d’abonnement et d’accès.</li>
    <li>données ESG/conformité (définitions d’indicateurs, valeurs de mesure, liens, suivi des seuils et attribution optionnelle aux exécutants).</li>
    <li>données IoT (gateways, associations de capteurs, règles d’alarme, statuts d’événements ; pas de dump de séries temporelles).</li>
    <li>fonctions optionnelles activées par le client : messages entre exécutants et back-office (texte, expéditeur, destinataire, heure), photos de l’album par unité avec les adresses e-mail destinataires, et photos de caméra chiffrées (Trace).</li>
</ul>

<h2>5. Obligations de WinProx</h2>

<p>WinProx s’engage à :</p>

<ul>
    <li>traiter les données uniquement sur instruction du client.</li>
    <li>mettre en œuvre des mesures de sécurité appropriées.</li>
    <li>restreindre l’accès aux personnes autorisées.</li>
    <li>garantir la confidentialité.</li>
</ul>

<h2>6. Sécurité</h2>

<p>WinProx met notamment en place :</p>

<ul>
    <li>isolation des tenants.</li>
    <li>contrôle d’accès.</li>
    <li>journalisation.</li>
    <li>sauvegardes quotidiennes automatiques via l’hébergeur (Cloud86), conservées 7 jours.</li>
    <li>objectifs de reprise : RPO ≈ 24 heures (perte de données max. depuis la dernière sauvegarde nocturne) ; RTO best effort, en principe sous 1 jour ouvrable.</li>
</ul>

<h2>7. {{ __('legal.documents.subprocessors') }}</h2>

<p>
    WinProx peut recourir à des tiers pour l’hébergement, l’infrastructure, l’e-mail, (le cas échéant) les paiements et (le cas échéant) la connexion Microsoft.
</p>

<p>
    Ces parties sont soigneusement sélectionnées et soumises à des garanties contractuelles appropriées. Un aperçu à jour est disponible sur
    <a href="{{ route('legal.subprocessors') }}">{{ __('legal.documents.subprocessors') }}</a>.
</p>

<h2>8. Violations de données</h2>

<p>
    WinProx informera le client sans retard injustifié en cas de violation de données personnelles.
</p>

<h2>9. Droits des personnes concernées</h2>

<p>
    WinProx assiste le client dans le traitement des demandes des personnes concernées, notamment via
    les fonctions de la plateforme pour l’export (Paramètres → Confidentialité &amp; export des données),
    la désactivation d’utilisateurs et la suppression self-service de l’organisation (Abonnement), comme décrit dans la
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a>.
</p>

<h2>10. Durées de conservation</h2>

<p>
    Les données sont conservées conformément à la politique de conservation décrite dans la
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a>, notamment :
</p>
<ul>
    <li>comptes utilisateurs : actif + 24 mois.</li>
    <li>issues et tâches : durée du contrat + 36 mois.</li>
    <li>contrôles d’unité : même durée de conservation que les issues et tâches.</li>
    <li>signalements QR non confirmés (retenue e-mail) : jusqu’à l’expiration du lien de confirmation (en général 60 minutes), puis suppression y compris les photos ; lignes de retenue confirmées jusqu’à 7 jours.</li>
    <li>journaux : 6 mois.</li>
    <li>photos : 24 mois après clôture.</li>
    <li>mesures (climat intérieur Sense, mesures d’unité et mesures ESG) : 12 mois après la mesure la plus ancienne, les 6 premiers mois sont proposés pendant un mois sous forme de fichier zip dans Abonnement ; ensuite, ces mesures et le fichier sont supprimés. Cela se répète, de sorte qu’au moins 6 mois de mesures restent toujours disponibles. Les tâches de suivi d’une mesure suivent la durée de conservation des signalements et tâches.</li>
    <li>événements IoT et métadonnées gateway/capteur : durée du contrat + 36 mois (sauf suppression antérieure du tenant).</li>
    <li>sauvegardes opérationnelles d’infrastructure (hébergement/Cloud86) : 7 jours.</li>
    <li>instantané SQL technique après suppression complète de l’organisation (sans médias) : max. 30 jours.</li>
    <li>messages : 90 jours ; album photo par unité : 7 jours ; photos de caméra (Trace) : 7 jours.</li>
</ul>

<h2>11. Fin de l’accord</h2>

<p>
    À la fin de l’utilisation de la plateforme :
</p>

<ul>
    <li>le client peut exporter les données via la plateforme (JSON/ZIP) avant suppression.</li>
    <li>le client (administrateur) peut lancer une suppression complète du tenant en self-service (essai : exécution après confirmation e-mail ; payant : délai de 7 jours et exécution par l’administration WinProx).</li>
    <li>WinProx peut, pour un essai expiré sans abonnement et après avertissement, supprimer l’organisation automatiquement.</li>
    <li>les données actives sont définitivement effacées ; un instantané SQL technique sans fichiers médias est conservé max. 30 jours puis détruit.</li>
    <li>les autres données sont supprimées ou anonymisées conformément à la politique de conservation, sous réserve d’obligations légales de conservation ou de litigation holds.</li>
</ul>

<h2>12. Responsabilité</h2>

<p>
    La responsabilité de WinProx est limitée comme prévu dans les
    <a href="{{ route('legal.terms') }}">{{ __('legal.documents.terms') }}</a>.
</p>

<h2>13. Droit applicable</h2>

<p>
    Le présent accord est régi par le droit belge.
</p>
