<?php
/* SINTESIX · invio dei moduli «Parliamone» e «Lavora con noi»
   Riceve i dati del modulo e li spedisce per posta elettronica allo Studio.
   Da cambiare, se serve, solo le tre righe qui sotto. */

$DESTINATARIO = 'info@sintesix.it';      // a chi arrivano le richieste
$MITTENTE     = 'sito@sintesix.it';      // mittente tecnico: deve essere un indirizzo del dominio sintesix.it
$MAX_ALLEGATO = 5 * 1024 * 1024;         // peso massimo del curriculum: 5 MB

/* ------------------------------------------------------------------ */

$con_fetch = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';

function rispondi($ok, $messaggio, $stato = 200) {
  global $con_fetch;
  http_response_code($stato);
  if ($con_fetch) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => $ok, 'messaggio' => $messaggio), JSON_UNESCAPED_UNICODE);
  } else {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>SINTESIX</title><body style="font-family:system-ui,sans-serif;max-width:40em;margin:15vh auto;padding:0 24px;line-height:1.5">'
       . '<p>' . htmlspecialchars($messaggio, ENT_QUOTES, 'UTF-8') . '</p><p><a href="index.html">Torna al sito</a></p></body></html>';
  }
  exit;
}

function campo($nome, $max = 300) {
  $v = isset($_POST[$nome]) && is_string($_POST[$nome]) ? trim($_POST[$nome]) : '';
  return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
}

function una_riga($v) {                    // niente a-capo: non devono finire nelle intestazioni della mail
  return trim(preg_replace('/[\r\n\t]+/', ' ', $v));
}

function intestazione($v) {                // oggetto e nomi con lettere accentate
  return '=?UTF-8?B?' . base64_encode($v) . '?=';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  rispondi(false, 'Questa pagina riceve soltanto i moduli del sito.', 405);
}

// campo-trappola: le persone non lo vedono; se è compilato, è un invio automatico. Si risponde come se fosse andato.
if (campo('sito-web') !== '') {
  rispondi(true, 'Grazie. La richiesta è arrivata allo Studio.');
}

$modulo = campo('modulo', 20);
$nome   = una_riga(campo('nome', 120));
$email  = una_riga(campo('email', 200));

if ($modulo !== 'contatti' && $modulo !== 'candidatura') {
  rispondi(false, 'Il modulo non è stato riconosciuto. Scriveteci a info@sintesix.it.', 400);
}
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  rispondi(false, 'Servono il nome e un indirizzo e-mail valido.', 400);
}
if (campo('privacy') === '') {
  rispondi(false, 'Serve il consenso al trattamento dei dati.', 400);
}

$sedi = array('torino' => 'Torino', 'avigliana' => 'Avigliana', 'non-so-ancora' => 'Non so ancora');
$bisogni = array(
  'fiscale-e-contabilita' => 'Fiscale e contabilità',
  'lavoro-e-paghe'        => 'Lavoro e paghe',
  'consulenza-d-impresa'  => 'Consulenza d’impresa',
  'gestione-immobili'     => 'Gestione immobili e patrimoni',
  'altro'                 => 'Altro',
);
$sede = campo('sede', 30);
$sede = isset($sedi[$sede]) ? $sedi[$sede] : 'non indicata';

$allegato = null;

if ($modulo === 'contatti') {
  $messaggio = campo('messaggio', 5000);
  if ($messaggio === '') {
    rispondi(false, 'Manca il messaggio.', 400);
  }
  $bisogno = campo('bisogno', 40);
  $bisogno = isset($bisogni[$bisogno]) ? $bisogni[$bisogno] : 'non indicato';
  $oggetto = 'Richiesta dal sito: ' . $nome;
  $testo = "Richiesta arrivata dal modulo «Parliamone» del sito.\n\n"
         . "Nome e cognome: $nome\n"
         . 'Ragione sociale: ' . (una_riga(campo('ragione-sociale', 200)) ?: 'non indicata') . "\n"
         . "E-mail: $email\n"
         . 'Telefono: ' . (una_riga(campo('telefono', 40)) ?: 'non indicato') . "\n"
         . "Sede di riferimento: $sede\n"
         . "Bisogno: $bisogno\n\n"
         . "Messaggio:\n$messaggio\n";
  $grazie = 'Grazie. La richiesta è arrivata allo Studio: Vi rispondiamo al più presto.';
} else {
  $oggetto = 'Candidatura dal sito: ' . $nome;
  $testo = "Candidatura arrivata dal modulo «Lavora con noi» del sito.\n\n"
         . "Nome e cognome: $nome\n"
         . "E-mail: $email\n"
         . "Sede di preferenza: $sede\n";
  $grazie = 'Grazie. La candidatura è arrivata allo Studio.';

  if (isset($_FILES['curriculum']) && $_FILES['curriculum']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['curriculum'];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $MAX_ALLEGATO) {
      rispondi(false, 'Il curriculum è troppo pesante: il massimo è 5 MB.', 400);
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
      rispondi(false, 'Non siamo riusciti a leggere il curriculum. Riprovate, o mandatelo a info@sintesix.it.', 400);
    }
    $est = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $tipi = array(
      'pdf'  => 'application/pdf',
      'doc'  => 'application/msword',
      'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
      'odt'  => 'application/vnd.oasis.opendocument.text',
      'rtf'  => 'application/rtf',
    );
    if (!isset($tipi[$est])) {
      rispondi(false, 'Il curriculum va mandato in PDF, Word, ODT o RTF.', 400);
    }
    $allegato = array(
      'nome' => 'curriculum-' . preg_replace('/[^a-z0-9]+/i', '-', $nome) . '.' . $est,
      'tipo' => $tipi[$est],
      'dati' => file_get_contents($f['tmp_name']),
    );
    $testo .= "Curriculum: in allegato\n";
  } else {
    $testo .= "Curriculum: non allegato\n";
  }
}

$testo .= "\n--\nMessaggio inviato dal sito www.sintesix.it. Per rispondere basta usare «Rispondi».\n";

$intest = array(
  'From: ' . intestazione('Sito SINTESIX') . ' <' . $MITTENTE . '>',
  'Reply-To: ' . intestazione($nome) . ' <' . $email . '>',
  'MIME-Version: 1.0',
);

if ($allegato) {
  $confine = 'sintesix-' . bin2hex(random_bytes(12));
  $intest[] = 'Content-Type: multipart/mixed; boundary="' . $confine . '"';
  $corpo = "--$confine\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
         . chunk_split(base64_encode($testo)) . "\r\n"
         . "--$confine\r\n"
         . 'Content-Type: ' . $allegato['tipo'] . '; name="' . $allegato['nome'] . "\"\r\n"
         . "Content-Transfer-Encoding: base64\r\n"
         . 'Content-Disposition: attachment; filename="' . $allegato['nome'] . "\"\r\n\r\n"
         . chunk_split(base64_encode($allegato['dati'])) . "\r\n"
         . "--$confine--\r\n";
} else {
  $intest[] = 'Content-Type: text/plain; charset=UTF-8';
  $intest[] = 'Content-Transfer-Encoding: base64';
  $corpo = chunk_split(base64_encode($testo));
}

$spedita = @mail($DESTINATARIO, intestazione($oggetto), $corpo, implode("\r\n", $intest), '-f' . $MITTENTE);

if (!$spedita) {
  rispondi(false, 'Non siamo riusciti a inviare la richiesta. Scriveteci a info@sintesix.it o chiamate lo 011 50.70.211.', 500);
}
rispondi(true, $grazie);
