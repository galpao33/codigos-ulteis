🔹 1. Forçar download em botões

Adicionar no <head>
Adicionar classe download-button ao botão.

<script>
jQuery(document).ready(function() {
  var downloadButton = jQuery('.download-button');
     
  downloadButton.each(function(index) {
    jQuery(this).attr('download', '');
  });
});
</script>
🔹 2. Remover tooltip de imagens (hover)

Opção 1 – Remover apenas no hover

Adicionar no <head>:

<script>
jQuery(document).ready(function($) {
    $("img").mouseenter(function() {
        let $lwp_title = $(this).attr("title");
        $(this).attr("lwp_title", $lwp_title);
        $(this).attr("title", "");
    }).mouseleave(function() {
        let $lwp_title = $(this).attr("lwp_title");
        $(this).attr("title", $lwp_title);
        $(this).removeAttr("lwp_title");
    });
});
</script>

Opção 2 – Remover completamente

<script>
jQuery(document).ready(function($) {
    $("img").removeAttr("title");
});
</script>
🔹 3. Alterar texto "Read More" no módulo Blog (Divi)

Adicionar no <body>:

<script type="text/javascript">
(function($) {
$(document).ready(function() {
var newVal = 'Continuar Lendo';
$('.more-link').html(newVal);
});
})(jQuery);
</script>
🔹 4. CSS – Alinhamento vertical com Flexbox
.vertical-align { 
    display: flex; 
    flex-direction: column; 
    justify-content: center;
}
🔹 5. Forçar abertura de Pop-up (Divi Area)
Abrir imediatamente ao carregar:
<script>
(function() {
  DiviArea.addAction('ready', function() {
    var popupId = 'your-id';
    DiviArea.show(popupId);
  });
})();
</script>
Abrir após 2 segundos:
<script>
(function() {
  DiviArea.addAction('ready', function() {
    var popupId = 'your-id';

    window.setTimeout(function() {
        DiviArea.show(popupId);
    }, 2000);
  });
})();
</script>
🔹 6. Corrigir erro “ET_Builder is not defined” (Divi)

No arquivo wp-config.php, alterar:

define('FS_METHOD','ftpext');

para:

define('FS_METHOD','direct');
🔹 7. Corrigir erro de Conteúdo Misto (HTTP/HTTPS)

Guia de referência:
Locaweb – Como corrigir conteúdo misto no WordPress.

🔹 8. Corrigir SMTP bloqueado (VPS)

Verificar bloqueio de porta SMTP na VPS e configurações do servidor de envio.

🔹 9. Igualar altura do Grid do Blog (Divi)

Tutorial de referência: Pee-Aye Creative – Equal Height Blog Grid.

🔹 10. Alinhamento à direita com Flex
display:flex !important;
justify-content: flex-end !important;
🔹 11. Estilização da Paginação (Divi / WP-PageNavi)
.wp-pagenavi a,
.wp-pagenavi span {
    border-color:#446084;
    border:2px solid !important;
    font-size: 1em !important;
    line-height: 1em;
    padding: 0.45em 0.8em !important;
    border-radius: 100px;
    transition: all .5s;
}

.wp-pagenavi span.current {
    background-color: #00b964;
    color: white !important;
}

.wp-pagenavi a:hover {
    background-color: #00b964;
    color: white !important;
}

.wp-pagenavi {
    border-top: none;
    text-align: center;
}
🔹 12. Forçar instalação de plugins sem FTP

No wp-config.php, adicionar:

define('FS_METHOD', 'direct');
🔹 13. Atualizar automaticamente o ano no Footer
<p style="text-align: center;">
<span id="anoAtual"></span> - Nome da empresa. Todos os direitos reservados.
</p>

<script>
  document.getElementById("anoAtual").textContent = new Date().getFullYear();
</script>
🔹 14. Media Queries padrão
/* Mobile */
@media (max-width: 768px) {

}

/* Notebook */
@media (min-width: 1300px) and (max-width: 1600px) {

}

/* Desktop */
@media (min-width: 1601px) and (max-width: 1920px) {

}

/* Ultra-wide */
@media (min-width: 2561px) {

}
