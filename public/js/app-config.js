// Configuration front-end de TechShop.
//
// Correction VULN-05 (secrets exposés côté client, CWE-798).
// Ce fichier est téléchargé par le navigateur : tout ce qu'il contient est
// public, y compris pour un utilisateur non authentifié. Il ne doit donc
// contenir que des valeurs non sensibles.
//
// Les secrets retirés d'ici (clé de stockage objet, clé cartographie, mot de
// passe d'administration) vivent désormais côté serveur, dans des variables
// d'environnement lues par PHP. Le navigateur n'y accède jamais directement :
//   - pour le stockage objet, le serveur génère une URL pré-signée à durée
//     limitée et ne renvoie que cette URL ;
//   - pour une clé de service tierce, le serveur fait l'appel lui-même et
//     expose un point d'entrée applicatif.
window.APP_CONFIG = {
  apiBaseUrl: "/api",
  defaultCurrency: "EUR",
  itemsPerPage: 20,
};
