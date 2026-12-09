export type StatutSync =
  | "frais"
  | "perime"
  | "extrait"
  | "en_cours"
  | "fige"
  | "excel"
  | "apercu"
  | "fichier"
  | "absent"
  | "erreur";

export interface PresetSync {
  preset: string;
  libelle: string;
  statut: StatutSync;
  mode: "enregistre" | "apercu";
  plage_effective: {
    debut: string;
    fin: string;
    ignore_debut_topbar: boolean;
  };
  snapshot_id: number | null;
  lot_id: number | null;
  extrait_le: string | null;
  nb_lignes: number | null;
  montant_total: string | null;
  fichier_nom: string | null;
  lancement_id: number | null;
  message: string | null;
}

export interface ReponseSync {
  presets: PresetSync[];
  plage: {
    debut: string;
    fin: string;
    periode_id: number | null;
  };
  jobs?: Array<{ lancement_id: number }>;
  attendu?: boolean;
  origine?: string;
  synchro_en_cours?: boolean;
  derniere_synchro_at?: string | null;
}
