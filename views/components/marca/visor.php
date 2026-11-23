<?php
/**
 * ┌───────────────────────────────────────────────────────────────┐
 * │  MARCA — compartido por la landing del restaurante y la de la │
 * │  panadería.                                                   │
 * └───────────────────────────────────────────────────────────────┘
 *
 * El visor de fotos. Lo abre lightbox.js sobre cualquier [data-zoom] de la
 * página, así que basta con incluirlo una vez al final del <body>.
 *
 * Es una rejilla de tres filas (_lightbox.scss): arriba contador, pie y
 * cerrar; en medio la foto entre las dos flechas, con todo el alto que queda;
 * abajo la pista. El orden del marcado es el del tabulador: cerrar,
 * anterior, siguiente.
 */
?>
<?php /* Lightbox. Lleva data-tono="verde" como la banda oscura de la
         landing: es lo que hace que sus textos, líneas y acento se resuelvan
         solos. Sin el tono heredaba la capa 3 de :root —pensada para fondo
         crema— y pintaba tinta verde sobre el fondo hondo del visor.
         Ya no hay botones de lupa que digan cómo acercar, así que lo dice la
         descripción del diálogo (lbAyuda): es lo que el lector de pantalla lee
         al abrir, junto con el nombre, mientras el foco cae en cerrar. En
         aria-keyshortcuts el «+» se escribe Plus: suelto es el separador de
         modificadores y la lista quedaba inválida. */ ?>
<div class="lightbox" id="lightbox" data-tono="verde" role="dialog" aria-modal="true" aria-label="Foto ampliada" aria-describedby="lbAyuda" aria-keyshortcuts="Plus - 0" aria-hidden="true">
  <p class="sr-only" id="lbAyuda">Más y menos acercan y alejan la foto, cero la devuelve a su tamaño; las flechas pasan de foto o, ampliada, la recorren; Escape cierra.</p>
  <div class="lightbox__counter"><b id="lbCur">1</b> / <span id="lbTotal">1</span></div>
  <?php /* El pie va arriba, entre el contador y cerrar: debajo de la foto le
           quitaba alto, y la foto es lo que se viene a ver. */ ?>
  <div class="lightbox__cap"><div class="t" id="lbT"></div><div class="n" id="lbN"></div></div>
  <?php /* Iconos dibujados y no los glifos ✕ ‹ ›: los pinta la fuente del
           sistema, no heredan el color y cambian de forma entre plataformas. */ ?>
  <button type="button" class="lightbox__close" id="lbClose" aria-label="Cerrar"><svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4l12 12M16 4L4 16"/></svg></button>
  <button type="button" class="lightbox__nav prev" id="lbPrev" aria-label="Foto anterior"><svg viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12.5 4 6.5 10l6 6"/></svg></button>
  <?php /* El visor recorta la foto y es lo que se acerca: la imagen se escala
           y se desplaza DENTRO de él (lightbox.js). Es también la pieza que
           hace el morfo con la miniatura, así que la foto ampliada crece y se
           encoge con su recorte puesto. `draggable="false"`: el arrastre es
           para recorrer la foto ampliada, no para sacarla de la página. */ ?>
  <div class="lightbox__escena">
    <div class="lightbox__img" id="lbVisor"><img id="lbImg" alt="" draggable="false" /></div>
  </div>
  <button type="button" class="lightbox__nav next" id="lbNext" aria-label="Foto siguiente"><svg viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7.5 4l6 6-6 6"/></svg></button>
  <?php /* La pista nombra también las teclas: sin la barra de lupas, era el
           único sitio a la vista donde alguien con teclado podía enterarse de
           que + y 0 existen. */ ?>
  <p class="lightbox__hint">
    <span class="lightbox__hint-reposo">Clic o + para acercar · <span class="lightbox__hint-nav">← → para navegar · </span>Esc para cerrar</span>
    <span class="lightbox__hint-ampliada">Recorre con el ratón o las flechas · clic o 0 para alejar</span>
  </p>
  <p class="sr-only" id="lbAnuncio" aria-live="polite"></p>
</div>
