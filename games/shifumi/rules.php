<?php
declare(strict_types=1);

// Règles affichées sur la page du jeu (paragraphes séparés par une ligne vide).
return [
    "Objectif\nBattre votre adversaire au Pierre, Papier, Ciseaux : la pierre écrase les ciseaux, les ciseaux coupent le papier, le papier enveloppe la pierre.",
    "Déroulement\nLes deux joueurs choisissent leur coup en même temps, sans jamais voir celui de l'autre. Les trois choix sont toujours affichés à l'écran : cliquez sur Pierre, Papier ou Ciseaux pour verrouiller votre coup.",
    "Chronomètre\nVous disposez de 60 secondes pour choisir. Une fois validé, votre coup est verrouillé : impossible de le modifier. Il reste secret jusqu'à la révélation.",
    "Révélation\nDès que les deux coups sont posés, ils sont révélés simultanément et le serveur désigne le gagnant, ou prononce l'égalité si les coups sont identiques.",
    "Expiration\nSi le délai expire sans que vous ayez choisi, le coup « abandon » vous est attribué automatiquement : il perd face à la pierre, au papier et aux ciseaux. Si les deux joueurs sont en abandon, la partie est nulle et chacun récupère son engagement.",
];
