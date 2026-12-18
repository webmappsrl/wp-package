<?php
/**
 * Pagine delle aree di un overlay (oc:9120): ogni area di un overlay del config.json collegato a una pagina base ha
 * l'indirizzo `/<percorso della pagina base>/<slug del nome>` in ogni lingua, risolto al volo come i dettagli.
 *
 * Le righe «pagina base ↔ overlay» sono quelle del tema (filter `wmwp_area_page_rows`, che vincono) più quelle salvate
 * dal pannello in «Detail pages». Le aree si cercano nella copia del config.json e degli overlay che il plugin ha già:
 * niente indice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_AREA_PAGES_OPTION = 'wmwp_area_pages';
const WMWP_AREA_RULES_SIGNATURE = 'wmwp_area_rules_signature';
// Id della griglia dei percorsi delle pagine delle aree: `[wmwp_tracks_grid id="area" area="<layer id>"]`
const WMWP_AREA_GRID_ID = 'area';

/**
 * Una riga ripulita: pagina (id nella lingua predefinita) e url dell'overlay; null se manca uno dei due.
 *
 * @param mixed $row Riga del tema o del pannello.
 * @return array{page: int, overlay: string}|null
 */
function wmwp_area_clean_row( $row ): ?array {
	if ( ! is_array( $row ) ) {
		return null;
	}
	$page    = absint( $row['page'] ?? 0 );
	$overlay = esc_url_raw( (string) ( $row['overlay'] ?? '' ), [ 'http', 'https' ] );
	if ( $page <= 0 || '' === $overlay ) {
		return null;
	}
	return [
		'page'    => wmwp_area_original_page( $page ),
		'overlay' => $overlay,
	];
}

/** Pagina nella lingua predefinita: la pagina tradotta vale come l'originale, le righe sono una per pagina, non una per lingua. */
function wmwp_area_original_page( int $page ): int {
	$default  = (string) apply_filters( 'wpml_default_language', '' );
	$original = '' !== $default ? (int) apply_filters( 'wpml_object_id', $page, 'page', true, $default ) : $page;
	return $original > 0 ? $original : $page;
}

/** Pagina base di una riga nella lingua (la traduzione, se c'è; se no l'originale). */
function wmwp_area_page_in( array $row, string $lang ): int {
	$page = (int) apply_filters( 'wpml_object_id', (int) $row['page'], 'page', true, wmwp_detail_language_code( $lang ) );
	return $page > 0 ? $page : (int) $row['page'];
}

/**
 * Righe imposte dal tema (filter `wmwp_area_page_rows`), ripulite.
 *
 * @return list<array{page: int, overlay: string}>
 */
function wmwp_area_theme_rows(): array {
	$rows = apply_filters( 'wmwp_area_page_rows', [] );
	return array_values( array_filter( array_map( 'wmwp_area_clean_row', is_array( $rows ) ? $rows : [] ) ) );
}

/**
 * Righe in uso: prima quelle del tema, poi quelle salvate dal pannello. Si scartano la pagina non pubblicata, la pagina
 * o l'overlay già in una riga precedente e la pagina che è la base dei dettagli di tracce o POI (ne ruberebbe gli
 * indirizzi).
 *
 * @return list<array{page: int, overlay: string, theme: bool}>
 */
function wmwp_area_page_rows(): array {
	$detail_pages = array_filter( array_map( 'wmwp_detail_base_page', WMWP_DETAIL_TYPES ) );
	$saved        = get_option( WMWP_AREA_PAGES_OPTION, [] );
	$candidates   = [];
	foreach ( wmwp_area_theme_rows() as $row ) {
		$candidates[] = $row + [ 'theme' => true ];
	}
	foreach ( is_array( $saved ) ? $saved : [] as $row ) {
		$row = wmwp_area_clean_row( $row );
		if ( null !== $row ) {
			$candidates[] = $row + [ 'theme' => false ];
		}
	}
	$rows  = [];
	$pages = [];
	$urls  = [];
	foreach ( $candidates as $row ) {
		if ( isset( $pages[ $row['page'] ] ) || isset( $urls[ $row['overlay'] ] ) || in_array( $row['page'], $detail_pages, true ) || 'publish' !== get_post_status( $row['page'] ) ) {
			continue;
		}
		$pages[ $row['page'] ]   = true;
		$urls[ $row['overlay'] ] = true;
		$rows[]                  = $row;
	}
	return $rows;
}

/**
 * `sanitize_callback` delle righe del pannello: righe vuote, url non validi, doppioni e righe con una pagina o un
 * overlay già imposti dal tema tolti.
 *
 * @param mixed $value Valore inviato dal modulo.
 * @return list<array{page: int, overlay: string}>
 */
function wmwp_area_sanitize_rows( $value ): array {
	$pages = [];
	$urls  = [];
	foreach ( wmwp_area_theme_rows() as $row ) {
		$pages[ $row['page'] ]   = true;
		$urls[ $row['overlay'] ] = true;
	}
	$rows = [];
	foreach ( is_array( $value ) ? $value : [] as $row ) {
		$row = wmwp_area_clean_row( $row );
		if ( null === $row || isset( $pages[ $row['page'] ] ) || isset( $urls[ $row['overlay'] ] ) ) {
			continue;
		}
		$pages[ $row['page'] ]   = true;
		$urls[ $row['overlay'] ] = true;
		$rows[]                  = $row;
	}
	return $rows;
}

/** Overlay della riga di una pagina base (anche tradotta), '' se la pagina non è una base. */
function wmwp_area_page_overlay( int $page_id ): string {
	$page = $page_id > 0 ? wmwp_area_original_page( $page_id ) : 0;
	foreach ( $page > 0 ? wmwp_area_page_rows() : [] as $candidate ) {
		if ( $candidate['page'] === $page ) {
			return $candidate['overlay'];
		}
	}
	return '';
}

/**
 * Riga di un overlay, null se l'overlay non ha una pagina base.
 *
 * @return array{page: int, overlay: string, theme: bool}|null
 */
function wmwp_area_row_for_overlay( string $overlay ): ?array {
	foreach ( wmwp_area_page_rows() as $row ) {
		if ( $row['overlay'] === $overlay ) {
			return $row;
		}
	}
	return null;
}

/**
 * Righe salvate dal pannello e non in uso perché la pagina non è pubblicata (bozza, programmata, privata): il pannello
 * le mostra inattive, così al salvataggio non si perdono e tornano in uso quando la pagina si pubblica. Le righe che
 * ripetono una pagina o un overlay già in uso, o la base dei dettagli, restano fuori.
 *
 * @return list<array{page: int, overlay: string, theme: bool}>
 */
function wmwp_area_inactive_rows(): array {
	$active       = wmwp_area_page_rows();
	$pages        = array_fill_keys( array_column( $active, 'page' ), true );
	$urls         = array_fill_keys( array_column( $active, 'overlay' ), true );
	$detail_pages = array_filter( array_map( 'wmwp_detail_base_page', WMWP_DETAIL_TYPES ) );
	$saved        = get_option( WMWP_AREA_PAGES_OPTION, [] );
	$rows         = [];
	foreach ( is_array( $saved ) ? $saved : [] as $row ) {
		$row    = wmwp_area_clean_row( $row );
		$status = null === $row ? false : get_post_status( $row['page'] );
		if ( null === $row || false === $status || 'publish' === $status || isset( $pages[ $row['page'] ] ) || isset( $urls[ $row['overlay'] ] ) || in_array( $row['page'], $detail_pages, true ) ) {
			continue;
		}
		$pages[ $row['page'] ]   = true;
		$urls[ $row['overlay'] ] = true;
		$rows[]                  = $row + [ 'theme' => false ];
	}
	return $rows;
}

/** Sezione «Area pages» del pannello: righe del tema disattivate, righe salvate (anche inattive) e una vuota per aggiungerne. */
function wmwp_area_pages_settings_html(): string {
	$overlays = wmwp_app_overlays( wmwp_detail_languages()[0] );
	$known    = array_column( $overlays, 'label', 'url' );
	$rows     = array_merge( wmwp_area_page_rows(), wmwp_area_inactive_rows() );
	$rows[]   = [
		'page'    => 0,
		'overlay' => '',
		'theme'   => false,
	];
	ob_start();
	?>
	<h3><?php echo esc_html__( 'Area pages', 'wp-package' ); ?></h3>
	<p><?php echo esc_html__( 'Every area of the overlay gets the address /<page path>/<area name>.', 'wp-package' ); ?></p>
	<table class="form-table" role="presentation">
		<?php
		$index = 0;
		$fixed = 0;
		foreach ( $rows as $row ) :
			$theme   = $row['theme'];
			$prefix  = $theme ? 'wmwp_area_theme_' . $fixed : WMWP_AREA_PAGES_OPTION . '_' . $index;
			$name    = WMWP_AREA_PAGES_OPTION . '[' . $index . ']';
			$missing = '' !== $row['overlay'] && ! isset( $known[ $row['overlay'] ] );
			$status  = 0 === $row['page'] ? 'publish' : (string) get_post_status( $row['page'] );
			?>
			<tr>
				<th scope="row"><?php echo esc_html( 0 === $row['page'] ? __( 'New row', 'wp-package' ) : get_the_title( $row['page'] ) ); ?></th>
				<td>
					<fieldset>
						<p>
							<label for="<?php echo esc_attr( $prefix ); ?>_page"><?php echo esc_html__( 'Page', 'wp-package' ); ?></label>
							<?php
							$dropdown = wp_dropdown_pages(
								[
									'name'              => esc_attr( $theme ? '' : $name . '[page]' ),
									'id'                => esc_attr( $prefix . '_page' ),
									'selected'          => (int) $row['page'],
									'show_option_none'  => esc_html__( '— Select —', 'wp-package' ),
									'option_none_value' => '0',
									// Una riga inattiva tiene la sua pagina fra le scelte, anche se non è pubblicata
									'post_status'       => array_unique( [ 'publish', $status ] ),
									'echo'              => 0,
								]
							);
							echo $theme ? str_replace( '<select ', '<select disabled ', $dropdown ) : $dropdown; // phpcs:ignore WordPress.Security.EscapeOutput -- markup di wp_dropdown_pages
							?>
						</p>
						<p>
							<label for="<?php echo esc_attr( $prefix ); ?>_overlay"><?php echo esc_html__( 'Overlay', 'wp-package' ); ?></label>
							<select id="<?php echo esc_attr( $prefix ); ?>_overlay"<?php echo $theme ? ' disabled' : ' name="' . esc_attr( $name . '[overlay]' ) . '"'; ?>>
								<option value=""><?php echo esc_html__( '— Select —', 'wp-package' ); ?></option>
								<?php foreach ( $known as $url => $label ) : ?>
									<option value="<?php echo esc_attr( $url ); ?>" <?php selected( $row['overlay'], $url ); ?>><?php echo esc_html( '' !== $label ? $label : $url ); ?></option>
								<?php endforeach; ?>
								<?php if ( $missing ) : ?>
									<option value="<?php echo esc_attr( $row['overlay'] ); ?>" selected><?php echo esc_html( $row['overlay'] ); ?></option>
								<?php endif; ?>
							</select>
						</p>
						<?php if ( $missing ) : ?>
							<p class="description"><?php echo esc_html__( 'This overlay is not in the app configuration: its area pages answer 404.', 'wp-package' ); ?></p>
						<?php endif; ?>
						<?php if ( 'publish' !== $status ) : ?>
							<p class="description"><?php echo esc_html__( 'The page is not published: the row is inactive until it is.', 'wp-package' ); ?></p>
						<?php endif; ?>
						<?php if ( $theme ) : ?>
							<p class="description"><?php echo esc_html__( 'Set by the theme: changes here have no effect.', 'wp-package' ); ?></p>
						<?php elseif ( 0 !== $row['page'] ) : ?>
							<p class="description"><?php echo esc_html__( 'To remove the row, choose «— Select —».', 'wp-package' ); ?></p>
						<?php endif; ?>
					</fieldset>
				</td>
			</tr>
			<?php
			$theme ? ++$fixed : ++$index;
		endforeach;
		?>
	</table>
	<?php
	return (string) ob_get_clean();
}

/** Percorso della pagina base di una riga in una lingua (la pagina tradotta, se c'è), '' se la pagina non c'è. */
function wmwp_area_base( array $row, string $lang ): string {
	$page = wmwp_area_page_in( $row, $lang );
	return 'publish' === get_post_status( $page ) ? trim( (string) get_page_uri( $page ), '/' ) : '';
}

/**
 * Basi delle pagine delle aree, in tutte le lingue: tolte quelle riservate a WordPress e quelle dei dettagli.
 *
 * @return list<string>
 */
function wmwp_area_bases(): array {
	$bases = [];
	foreach ( wmwp_area_page_rows() as $row ) {
		foreach ( wmwp_detail_languages() as $lang ) {
			$bases[] = wmwp_area_base( $row, $lang );
		}
	}
	return array_values( array_diff( array_unique( array_filter( $bases ) ), WMWP_DETAIL_RESERVED_BASES, wmwp_detail_bases() ) );
}

/**
 * Overlay della riga nella copia degli overlay; null se la copia del config.json o degli overlay non c'è (pagina non
 * disponibile), `[]` se l'overlay non è più nel config.json.
 *
 * @return array<string, mixed>|null
 */
function wmwp_area_overlay( array $row, string $lang ): ?array {
	if ( null === wmwp_app_config() ) {
		return null;
	}
	$overlays = wmwp_app_overlays( $lang );
	if ( ! $overlays ) {
		return null;
	}
	foreach ( $overlays as $overlay ) {
		if ( $overlay['url'] === $row['overlay'] ) {
			return $overlay;
		}
	}
	return [];
}

/**
 * Slug → layer id delle aree dell'overlay di una riga, in una lingua. Lo slug è quello del nome dell'area; con due aree
 * dello stesso overlay e lo stesso slug, la prima per layer id tiene lo slug e le altre prendono `<slug>-<layer id>`,
 * che non cambia quando arrivano o se ne vanno altre aree. Null senza copia del config.json o degli overlay.
 * Restano in memoria per la richiesta, per overlay e lingua: la mappa chiede l'indirizzo di ogni area, e ricalcolarli
 * ogni volta costava circa 28 ms sulla home con 39 aree (oc:9120). Si svuotano quando cambiano config.json e overlay.
 *
 * @return array<string, int>|null
 */
function wmwp_area_slugs( array $row, string $lang ): ?array {
	$lang = wmwp_detail_language_code( $lang );
	$key  = (string) $row['overlay'] . '|' . $lang;
	if ( isset( $GLOBALS['wmwp_area_slugs'][ $key ] ) ) {
		return $GLOBALS['wmwp_area_slugs'][ $key ];
	}
	$overlay = wmwp_area_overlay( $row, $lang );
	if ( null === $overlay ) {
		return null;
	}
	$areas = (array) ( $overlay['areas'] ?? [] );
	usort( $areas, fn( array $a, array $b ): int => (int) $a['layer_id'] <=> (int) $b['layer_id'] );
	$slugs = [];
	foreach ( $areas as $area ) {
		$id   = (int) $area['layer_id'];
		$slug = wmwp_detail_slug( (string) $area['label'], $id );
		$slugs[ isset( $slugs[ $slug ] ) ? $slug . '-' . $id : $slug ] = $id;
	}
	$GLOBALS['wmwp_area_slugs'][ $key ] = $slugs;
	return $slugs;
}

/** Svuota gli slug delle aree in memoria (wmwp_area_slugs()). */
function wmwp_area_slugs_reset(): void {
	unset( $GLOBALS['wmwp_area_slugs'] );
}
// Config.json, overlay o shard nuovi nella stessa richiesta (rinnovo dalla pagina, impostazioni salvate, test): slug da
// ricalcolare
foreach ( [ WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_APP_OVERLAYS_OPTION, WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID ] as $wmwp_area_option ) {
	foreach ( [ 'add_option_', 'update_option_', 'delete_option_' ] as $wmwp_area_action ) {
		add_action( $wmwp_area_action . $wmwp_area_option, 'wmwp_area_slugs_reset', 10, 0 );
	}
}
unset( $wmwp_area_option, $wmwp_area_action );

/**
 * Area di un percorso `<base>/<slug>`, con la risposta da dare: 200 con riga e layer id, 404, 503 senza copia del
 * config.json o degli overlay.
 *
 * @return array{status: int, row?: array, id?: int}
 */
function wmwp_area_resolve( string $lang, string $path ): array {
	[ $base, $slug ] = wmwp_detail_split_path( wmwp_detail_normalize_path( $path ) );
	if ( '' === $base ) {
		return [ 'status' => 404 ];
	}
	foreach ( wmwp_area_page_rows() as $row ) {
		if ( wmwp_area_base( $row, $lang ) !== $base ) {
			continue;
		}
		$slugs = wmwp_area_slugs( $row, $lang );
		if ( null === $slugs ) {
			return [ 'status' => 503 ];
		}
		return isset( $slugs[ $slug ] ) ? [ 'status' => 200, 'row' => $row, 'id' => $slugs[ $slug ] ] : [ 'status' => 404 ];
	}
	return [ 'status' => 404 ];
}

/** URL assoluto della pagina di un'area in una lingua, '' se l'area non è nell'overlay della riga. */
function wmwp_area_url( array $row, int $layer_id, string $lang ): string {
	// Codice di WPML anche dalla lingua in due lettere della mappa: con «en» la pagina tradotta non si trova (oc:9120)
	$lang = wmwp_detail_language_code( $lang );
	$slug = array_search( $layer_id, (array) wmwp_area_slugs( $row, $lang ), true );
	$base = wmwp_area_base( $row, $lang );
	if ( false === $slug || '' === $base ) {
		return '';
	}
	// La home senza filtri di lingua: il prefisso lo mette WPML per la lingua chiesta, come wmwp_detail_url()
	$url = untrailingslashit( (string) get_option( 'home' ) ) . '/' . $base . '/' . $slug . '/';
	return (string) apply_filters( 'wpml_permalink', $url, $lang );
}

/** URL della pagina di un'area dall'overlay della mappa, '' se l'overlay non ha una pagina base. */
function wmwp_area_url_for( string $overlay, int $layer_id, string $lang ): string {
	$row = wmwp_area_row_for_overlay( $overlay );
	return null === $row ? '' : wmwp_area_url( $row, $layer_id, $lang );
}

/**
 * Indirizzo di una conversione di Spatie Media Library (`thumbnail_1920_1080`, `thumbnail_1440_500`…) di un media del
 * config.json: stesso percorso dell'originale, nella cartella `conversions`, con il nome del file senza estensione e
 * `-<conversione>.jpg`. Null se lo shard non l'ha generata (`generated_conversions`) o se mancano indirizzo e file.
 *
 * @param array<string, mixed> $media Media del config.json (`MAP.layers[].media[]`).
 */
function wmwp_media_conversion_url( array $media, string $name ): ?string {
	$url  = (string) ( $media['original_url'] ?? '' );
	$file = (string) ( $media['file_name'] ?? '' );
	if ( '' === $url || '' === $file || true !== ( $media['generated_conversions'][ $name ] ?? null ) ) {
		return null;
	}
	// Estensione tolta senza pathinfo(), che con le lettere accentate dipende dal locale di PHP
	$base = (string) preg_replace( '/\.[^.]*$/', '', $file );
	return esc_url_raw( substr( $url, 0, (int) strrpos( $url, '/' ) ) . '/conversions/' . $base . '-' . $name . '.jpg' );
}

/**
 * Il media della foto mostrata di un layer del config.json: quello il cui id è nell'indirizzo di `feature_image`
 * (`…/media/<id>/…`), se no il primo. Un layer può avere più foto, e `media` non ha un ordine fisso (su forestas il
 * layer 1 ne ha due, e `media[0]` cambia fra dev e produzione): la foto grande e i crediti devono essere quelli della
 * miniatura (oc:9190). Lista vuota senza media.
 *
 * @param array<string, mixed> $layer Layer di `MAP.layers`.
 * @return array<string, mixed>
 */
function wmwp_layer_media( array $layer ): array {
	$media = array_values( array_filter( (array) ( $layer['media'] ?? [] ), 'is_array' ) );
	if ( ! $media ) {
		return [];
	}
	$feature = $layer['feature_image'] ?? null;
	$feature = is_array( $feature ) ? ( $feature['thumbnail'] ?? ( $feature['url'] ?? '' ) ) : $feature;
	if ( is_string( $feature ) && 1 === preg_match( '#/media/(\d+)/#', $feature, $match ) ) {
		foreach ( $media as $item ) {
			if ( (int) ( $item['id'] ?? 0 ) === (int) $match[1] ) {
				return $item;
			}
		}
	}
	return $media[0];
}

/**
 * Didascalia, autore e crediti di un media del config.json (custom properties scritte in Nova, `ImageCredits` di
 * wm-package, oc:9190). La didascalia è un testo o un oggetto per lingua: lingua della pagina, poi italiano. Un valore
 * assente o vuoto è null; un media senza custom properties le ha come lista vuota. `caption_lang` è la lingua della
 * didascalia quando non è quella della pagina (come `description_lang` delle aree), se no null: un testo semplice è
 * il campo unico di Nova, in italiano, e su una pagina inglese lo screen reader lo deve leggere con la voce italiana.
 *
 * @param array<string, mixed> $media Media del config.json.
 * @return array{caption: ?string, caption_lang: ?string, author: ?string, credits: ?string}
 */
function wmwp_media_credits( array $media, string $lang ): array {
	$props   = is_array( $media['custom_properties'] ?? null ) ? $media['custom_properties'] : [];
	$text    = fn( $value ): ?string => is_scalar( $value ) && '' !== trim( (string) $value ) ? trim( (string) $value ) : null;
	$short   = strtolower( substr( $lang, 0, 2 ) );
	$caption = $props['caption'] ?? null;
	$from    = 'it';
	if ( is_array( $caption ) ) {
		$found = null;
		foreach ( [ $lang, $short, 'it' ] as $key ) {
			$found = $text( $caption[ $key ] ?? null );
			if ( null !== $found ) {
				$from = strtolower( substr( (string) $key, 0, 2 ) );
				break;
			}
		}
		$caption = $found;
	}
	$caption = $text( $caption );
	return [
		'caption'      => $caption,
		'caption_lang' => null !== $caption && $from !== $short ? $from : null,
		'author'       => $text( $props['author'] ?? null ),
		'credits'      => $text( $props['credits'] ?? null ),
	];
}

/**
 * Un indirizzo dentro `srcset`: virgole e spazi codificati, perché lì separano le voci e la larghezza (il file della
 * foto di un'area può avere una virgola nel nome).
 */
function wmwp_srcset_url( string $url ): string {
	return str_replace( [ ',', ' ' ], [ '%2C', '%20' ], $url );
}

/**
 * Foto di un layer del config.json: l'originale, la conversione 1440×500 per una testata (se lo shard l'ha generata,
 * se no l'originale), la miniatura di `feature_image` (400×200), e didascalia, autore e crediti nella lingua
 * (wmwp_media_credits(), oc:9190). Null senza foto.
 *
 * @param array<string, mixed> $layer Layer di `MAP.layers`.
 * @param string               $lang  Lingua della didascalia; vuota, quella della pagina.
 * @return array{url: string, large: string, thumbnail: string, caption: ?string, caption_lang: ?string, author: ?string, credits: ?string}|null
 */
function wmwp_area_photo( array $layer, string $lang = '' ): ?array {
	$feature = $layer['feature_image'] ?? null;
	$feature = is_array( $feature ) ? ( $feature['thumbnail'] ?? ( $feature['url'] ?? '' ) ) : $feature;
	$feature = is_string( $feature ) ? esc_url_raw( $feature ) : '';
	$media   = wmwp_layer_media( $layer );
	$credits = wmwp_media_credits( $media, '' !== $lang ? $lang : wmwp_current_lang() );
	$url     = esc_url_raw( (string) ( $media['original_url'] ?? '' ) );
	if ( '' === $url ) {
		return '' === $feature ? null : [ 'url' => $feature, 'large' => $feature, 'thumbnail' => $feature ] + $credits;
	}
	return [
		'url'       => $url,
		'large'     => wmwp_media_conversion_url( $media, 'thumbnail_1440_500' ) ?? $url,
		'thumbnail' => '' !== $feature ? $feature : $url,
	] + $credits;
}

/**
 * Dati della pagina di un'area per il template: `type` ('area'), `id` (layer id), `lang`, `path`, `url`, `urls`
 * (lingua → URL), `name` e `description` nella lingua (testo senza tag) con `name_lang` e `description_lang` (lingua
 * del testo quando è di ripiego, se no null), `photo` (wmwp_area_photo()), `count` (percorsi, null senza copia delle
 * tracce), `page` e `page_url` (pagina base nella lingua), `overlay` e `overlay_label`.
 *
 * @return array<string, mixed>
 */
function wmwp_area_build( array $row, int $layer_id, string $lang ): array {
	$overlay     = (array) wmwp_area_overlay( $row, $lang );
	$labels      = array_column( (array) ( $overlay['areas'] ?? [] ), null, 'layer_id' );
	$layer       = wmwp_app_layers_by_id( (array) wmwp_app_config() )[ $layer_id ] ?? [];
	$title       = wmwp_app_label( $layer['title'] ?? $layer['name'] ?? [], $lang );
	$description = wmwp_app_label( $layer['description'] ?? [], $lang );
	$counts      = wmwp_tracks_counts();
	$page        = wmwp_area_page_in( $row, $lang );
	$url         = wmwp_area_url( $row, $layer_id, $lang );
	return [
		'type'             => 'area',
		'id'               => $layer_id,
		'lang'             => $lang,
		'path'             => trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ),
		'url'              => $url,
		'urls'             => wmwp_area_urls( $row, $layer_id ),
		'name'             => '' !== $title['text'] ? $title['text'] : (string) ( $labels[ $layer_id ]['label'] ?? $layer_id ),
		'name_lang'        => '' !== $title['text'] ? $title['lang'] : ( $labels[ $layer_id ]['label_lang'] ?? null ),
		'description'      => trim( wp_strip_all_tags( $description['text'] ) ),
		'description_lang' => $description['lang'],
		'photo'            => wmwp_area_photo( $layer, $lang ),
		'count'            => null === $counts ? null : (int) ( $counts['layers'][ $layer_id ] ?? 0 ),
		'page'             => $page,
		'page_url'         => (string) get_permalink( $page ),
		'overlay'          => (string) $row['overlay'],
		'overlay_label'    => (string) ( $overlay['label'] ?? '' ),
	];
}

/**
 * Pagina dell'area della richiesta, null se non è una pagina di un'area. È la variabile `$area` del template.
 *
 * @return array<string, mixed>|null
 */
function wmwp_area_current(): ?array {
	return isset( $GLOBALS['wmwp_area'] ) && is_array( $GLOBALS['wmwp_area'] ) ? $GLOBALS['wmwp_area'] : null;
}

/**
 * URL per lingua della pagina dell'area della richiesta, anche prima del `template_redirect` (dalla query var): servono
 * al selettore di lingua di WPML. Vuoto se la richiesta non è una pagina di un'area.
 *
 * @return array<string, string>
 */
function wmwp_area_request_urls(): array {
	$area = wmwp_area_current();
	if ( $area ) {
		return (array) $area['urls'];
	}
	$path = (string) get_query_var( 'wmwp_area_path' );
	if ( '' === $path ) {
		return [];
	}
	$result = wmwp_area_resolve( wmwp_detail_current_language(), $path );
	if ( 200 !== $result['status'] ) {
		return [];
	}
	return wmwp_area_urls( $result['row'], (int) $result['id'] );
}

/**
 * URL della pagina di un'area in ogni lingua del sito (lingua → URL), senza le lingue in cui non c'è.
 *
 * @return array<string, string>
 */
function wmwp_area_urls( array $row, int $layer_id ): array {
	$urls = [];
	foreach ( wmwp_detail_languages() as $code ) {
		$urls[ $code ] = wmwp_area_url( $row, $layer_id, $code );
	}
	return array_filter( $urls );
}

/**
 * URL per la sitemap: le aree di tutte le righe in ogni lingua, tranne quelle con 0 percorsi (nessun link del sito le
 * raggiunge); senza copia delle tracce il numero manca, non è zero, e l'area resta.
 *
 * @return list<string>
 */
function wmwp_area_sitemap_urls(): array {
	$counts = wmwp_tracks_counts();
	$urls   = [];
	foreach ( wmwp_area_page_rows() as $row ) {
		foreach ( wmwp_detail_languages() as $lang ) {
			foreach ( (array) wmwp_area_slugs( $row, $lang ) as $id ) {
				if ( null !== $counts && 0 === (int) ( $counts['layers'][ $id ] ?? 0 ) ) {
					continue;
				}
				$url = wmwp_area_url( $row, (int) $id, $lang );
				if ( '' !== $url ) {
					$urls[] = $url;
				}
			}
		}
	}
	return $urls;
}

// Griglia delle pagine delle aree: configurazione di base (percorsi, 12 per pagina, faccette degli overlay), che il tema
// sostituisce con la sua per l'id WMWP_AREA_GRID_ID
add_filter(
	'wmwp_grid_config',
	function ( $config, string $id ) {
		if ( null !== $config || WMWP_AREA_GRID_ID !== $id ) {
			return $config;
		}
		return [
			'type'     => 'tracks',
			'per_page' => 12,
			'facets'   => [ [ 'from_overlays' => true ] ],
		];
	},
	5,
	2
);

add_filter(
	'query_vars',
	function ( array $vars ): array {
		$vars[] = 'wmwp_area_path';
		return $vars;
	}
);

// Regole per le basi delle righe; si rigenerano (flush) solo quando cambiano le basi, la regola o la versione del plugin
add_action(
	'init',
	function () {
		$bases = wmwp_area_bases();
		$regex = $bases ? wmwp_detail_rewrite_regex( $bases ) : '';
		if ( '' !== $regex ) {
			add_rewrite_rule( $regex, 'index.php?wmwp_area_path=$matches[1]/$matches[2]', 'top' );
		}
		$signature = md5( wp_json_encode( [ $regex, WMWP_VERSION ] ) );
		if ( get_option( WMWP_AREA_RULES_SIGNATURE ) !== $signature ) {
			add_action(
				'wp_loaded',
				function () use ( $signature ) {
					flush_rewrite_rules( false );
					update_option( WMWP_AREA_RULES_SIGNATURE, $signature, false );
				}
			);
		}
	},
	20
);

/**
 * Filter `request`: una pagina vera con lo stesso percorso di un'area (es. una figlia della pagina base) la serve
 * WordPress.
 *
 * @param array<string, mixed> $vars Query var della richiesta.
 * @return array<string, mixed>
 */
function wmwp_area_request_vars( array $vars ): array {
	if ( isset( $vars['wmwp_area_path'] ) && get_page_by_path( (string) $vars['wmwp_area_path'] ) ) {
		$vars['pagename'] = (string) $vars['wmwp_area_path'];
		unset( $vars['wmwp_area_path'] );
	}
	return $vars;
}
add_filter( 'request', 'wmwp_area_request_vars' );

/** Risposta della pagina di un'area (`template_redirect`, priorità 1): 200 con i dati, 404, o 503 come i dettagli. */
function wmwp_area_template_redirect(): void {
	global $wp_query;
	$path = (string) get_query_var( 'wmwp_area_path' );
	if ( '' === $path ) {
		return;
	}
	$lang   = wmwp_detail_current_language();
	$result = wmwp_area_resolve( $lang, $path );
	if ( 503 === $result['status'] ) {
		$GLOBALS['wmwp_detail_unavailable'] = true;
		$wp_query->is_404                    = false;
		status_header( 503 );
		header( 'Retry-After: ' . WMWP_DETAIL_RETRY_AFTER );
		nocache_headers();
		return;
	}
	if ( 200 !== $result['status'] ) {
		$wp_query->set_404();
		status_header( 404 );
		return;
	}
	$GLOBALS['wmwp_area'] = wmwp_area_build( $result['row'], (int) $result['id'], $lang );
	$wp_query->is_404     = false;
	$wp_query->is_home    = false;
	status_header( 200 );
}
add_action( 'template_redirect', 'wmwp_area_template_redirect', 1 );

/** Template della pagina di un'area: `wp-package/area.php` del tema, se no quello del plugin. */
function wmwp_area_template_include( string $template ): string {
	return wmwp_area_current() ? wmwp_locate_template( 'area.php' ) : $template;
}
add_filter( 'template_include', 'wmwp_area_template_include', 99 );

add_filter(
	'body_class',
	function ( array $classes ): array {
		if ( wmwp_area_current() ) {
			$classes[] = 'wmwp-area';
		}
		return $classes;
	}
);
