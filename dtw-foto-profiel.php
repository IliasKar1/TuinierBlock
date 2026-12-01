<?php
/**
 * Plugin Name: DTW Foto-profiel (mu)
 * Description: Beheerdersroute om de foto's met een groot drukprofiel (1,8 MB per bestand) opnieuw op te slaan: kleuren omzetten naar sRGB en daarna zonder profiel en metadata bewaren, onder dezelfde bestandsnaam. Een kopie van elk bestand gaat eerst naar uploads/dtw-foto-backup/. Op productie pas actief als het bestand dtw-foto-profiel.flag in mu-plugins staat.
 * Author: Daan (web-dev-agent)
 * Version: 0.2.0
 *
 * Technische controle 22-11 (punt 2) en lijst marketing-manager 30-11 18:51 (punt 2).
 * GET  /wp-json/dtw/v1/foto-profiel?id=<bijlage>          : droog, toont bestanden en profielgrootte
 * POST /wp-json/dtw/v1/foto-profiel  {"id":<bijlage>,"doe":true} : omzetten
 */

defined('ABSPATH') || exit;

function dtw_fp_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') === 0) {
        return true;
    }
    return file_exists(WPMU_PLUGIN_DIR . '/dtw-foto-profiel.flag');
}

/** sRGB-profiel (Windows "sRGB Color Space Profile.icm", 3144 bytes). */
function dtw_fp_srgb() {
    return base64_decode('AAAMSExpbm8CEAAAbW50clJHQiBYWVogB84AAgAJAAYAMQAAYWNzcE1TRlQAAAAASUVDIHNSR0IAAAAAAAAAAAAAAAAAAPbWAAEAAAAA0y1IUCAgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAARY3BydAAAAVAAAAAzZGVzYwAAAYQAAABsd3RwdAAAAfAAAAAUYmtwdAAAAgQAAAAUclhZWgAAAhgAAAAUZ1hZWgAAAiwAAAAUYlhZWgAAAkAAAAAUZG1uZAAAAlQAAABwZG1kZAAAAsQAAACIdnVlZAAAA0wAAACGdmlldwAAA9QAAAAkbHVtaQAAA/gAAAAUbWVhcwAABAwAAAAkdGVjaAAABDAAAAAMclRSQwAABDwAAAgMZ1RSQwAABDwAAAgMYlRSQwAABDwAAAgMdGV4dAAAAABDb3B5cmlnaHQgKGMpIDE5OTggSGV3bGV0dC1QYWNrYXJkIENvbXBhbnkAAGRlc2MAAAAAAAAAEnNSR0IgSUVDNjE5NjYtMi4xAAAAAAAAAAAAAAASc1JHQiBJRUM2MTk2Ni0yLjEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFhZWiAAAAAAAADzUQABAAAAARbMWFlaIAAAAAAAAAAAAAAAAAAAAABYWVogAAAAAAAAb6IAADj1AAADkFhZWiAAAAAAAABimQAAt4UAABjaWFlaIAAAAAAAACSgAAAPhAAAts9kZXNjAAAAAAAAABZJRUMgaHR0cDovL3d3dy5pZWMuY2gAAAAAAAAAAAAAABZJRUMgaHR0cDovL3d3dy5pZWMuY2gAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAZGVzYwAAAAAAAAAuSUVDIDYxOTY2LTIuMSBEZWZhdWx0IFJHQiBjb2xvdXIgc3BhY2UgLSBzUkdCAAAAAAAAAAAAAAAuSUVDIDYxOTY2LTIuMSBEZWZhdWx0IFJHQiBjb2xvdXIgc3BhY2UgLSBzUkdCAAAAAAAAAAAAAAAAAAAAAAAAAAAAAGRlc2MAAAAAAAAALFJlZmVyZW5jZSBWaWV3aW5nIENvbmRpdGlvbiBpbiBJRUM2MTk2Ni0yLjEAAAAAAAAAAAAAACxSZWZlcmVuY2UgVmlld2luZyBDb25kaXRpb24gaW4gSUVDNjE5NjYtMi4xAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAB2aWV3AAAAAAATpP4AFF8uABDPFAAD7cwABBMLAANcngAAAAFYWVogAAAAAABMCVYAUAAAAFcf521lYXMAAAAAAAAAAQAAAAAAAAAAAAAAAAAAAAAAAAKPAAAAAnNpZyAAAAAAQ1JUIGN1cnYAAAAAAAAEAAAAAAUACgAPABQAGQAeACMAKAAtADIANwA7AEAARQBKAE8AVABZAF4AYwBoAG0AcgB3AHwAgQCGAIsAkACVAJoAnwCkAKkArgCyALcAvADBAMYAywDQANUA2wDgAOUA6wDwAPYA+wEBAQcBDQETARkBHwElASsBMgE4AT4BRQFMAVIBWQFgAWcBbgF1AXwBgwGLAZIBmgGhAakBsQG5AcEByQHRAdkB4QHpAfIB+gIDAgwCFAIdAiYCLwI4AkECSwJUAl0CZwJxAnoChAKOApgCogKsArYCwQLLAtUC4ALrAvUDAAMLAxYDIQMtAzgDQwNPA1oDZgNyA34DigOWA6IDrgO6A8cD0wPgA+wD+QQGBBMEIAQtBDsESARVBGMEcQR+BIwEmgSoBLYExATTBOEE8AT+BQ0FHAUrBToFSQVYBWcFdwWGBZYFpgW1BcUF1QXlBfYGBgYWBicGNwZIBlkGagZ7BowGnQavBsAG0QbjBvUHBwcZBysHPQdPB2EHdAeGB5kHrAe/B9IH5Qf4CAsIHwgyCEYIWghuCIIIlgiqCL4I0gjnCPsJEAklCToJTwlkCXkJjwmkCboJzwnlCfsKEQonCj0KVApqCoEKmAquCsUK3ArzCwsLIgs5C1ELaQuAC5gLsAvIC+EL+QwSDCoMQwxcDHUMjgynDMAM2QzzDQ0NJg1ADVoNdA2ODakNww3eDfgOEw4uDkkOZA5/DpsOtg7SDu4PCQ8lD0EPXg96D5YPsw/PD+wQCRAmEEMQYRB+EJsQuRDXEPURExExEU8RbRGMEaoRyRHoEgcSJhJFEmQShBKjEsMS4xMDEyMTQxNjE4MTpBPFE+UUBhQnFEkUahSLFK0UzhTwFRIVNBVWFXgVmxW9FeAWAxYmFkkWbBaPFrIW1hb6Fx0XQRdlF4kXrhfSF/cYGxhAGGUYihivGNUY+hkgGUUZaxmRGbcZ3RoEGioaURp3Gp4axRrsGxQbOxtjG4obshvaHAIcKhxSHHscoxzMHPUdHh1HHXAdmR3DHeweFh5AHmoelB6+HukfEx8+H2kflB+/H+ogFSBBIGwgmCDEIPAhHCFIIXUhoSHOIfsiJyJVIoIiryLdIwojOCNmI5QjwiPwJB8kTSR8JKsk2iUJJTglaCWXJccl9yYnJlcmhya3JugnGCdJJ3onqyfcKA0oPyhxKKIo1CkGKTgpaymdKdAqAio1KmgqmyrPKwIrNitpK50r0SwFLDksbiyiLNctDC1BLXYtqy3hLhYuTC6CLrcu7i8kL1ovkS/HL/4wNTBsMKQw2zESMUoxgjG6MfIyKjJjMpsy1DMNM0YzfzO4M/E0KzRlNJ402DUTNU01hzXCNf02NzZyNq426TckN2A3nDfXOBQ4UDiMOMg5BTlCOX85vDn5OjY6dDqyOu87LTtrO6o76DwnPGU8pDzjPSI9YT2hPeA+ID5gPqA+4D8hP2E/oj/iQCNAZECmQOdBKUFqQaxB7kIwQnJCtUL3QzpDfUPARANER0SKRM5FEkVVRZpF3kYiRmdGq0bwRzVHe0fASAVIS0iRSNdJHUljSalJ8Eo3Sn1KxEsMS1NLmkviTCpMcky6TQJNSk2TTdxOJU5uTrdPAE9JT5NP3VAnUHFQu1EGUVBRm1HmUjFSfFLHUxNTX1OqU/ZUQlSPVNtVKFV1VcJWD1ZcVqlW91dEV5JX4FgvWH1Yy1kaWWlZuFoHWlZaplr1W0VblVvlXDVchlzWXSddeF3JXhpebF69Xw9fYV+zYAVgV2CqYPxhT2GiYfViSWKcYvBjQ2OXY+tkQGSUZOllPWWSZedmPWaSZuhnPWeTZ+loP2iWaOxpQ2maafFqSGqfavdrT2una/9sV2yvbQhtYG25bhJua27Ebx5veG/RcCtwhnDgcTpxlXHwcktypnMBc11zuHQUdHB0zHUodYV14XY+dpt2+HdWd7N4EXhueMx5KnmJeed6RnqlewR7Y3vCfCF8gXzhfUF9oX4BfmJ+wn8jf4R/5YBHgKiBCoFrgc2CMIKSgvSDV4O6hB2EgITjhUeFq4YOhnKG14c7h5+IBIhpiM6JM4mZif6KZIrKizCLlov8jGOMyo0xjZiN/45mjs6PNo+ekAaQbpDWkT+RqJIRknqS45NNk7aUIJSKlPSVX5XJljSWn5cKl3WX4JhMmLiZJJmQmfyaaJrVm0Kbr5wcnImc951kndKeQJ6unx2fi5/6oGmg2KFHobaiJqKWowajdqPmpFakx6U4pammGqaLpv2nbqfgqFKoxKk3qamqHKqPqwKrdavprFys0K1ErbiuLa6hrxavi7AAsHWw6rFgsdayS7LCszizrrQltJy1E7WKtgG2ebbwt2i34LhZuNG5SrnCuju6tbsuu6e8IbybvRW9j74KvoS+/796v/XAcMDswWfB48JfwtvDWMPUxFHEzsVLxcjGRsbDx0HHv8g9yLzJOsm5yjjKt8s2y7bMNcy1zTXNtc42zrbPN8+40DnQutE80b7SP9LB00TTxtRJ1MvVTtXR1lXW2Ndc1+DYZNjo2WzZ8dp22vvbgNwF3IrdEN2W3hzeot8p36/gNuC94UThzOJT4tvjY+Pr5HPk/OWE5g3mlucf56noMui86Ubp0Opb6uXrcOv77IbtEe2c7ijutO9A78zwWPDl8XLx//KM8xnzp/Q09ML1UPXe9m32+/eK+Bn4qPk4+cf6V/rn+3f8B/yY/Sn9uv5L/tz/bf//');
}

function dtw_fp_bestanden($id) {
    $orig = get_attached_file($id);
    if (!$orig || !file_exists($orig)) {
        return array();
    }
    $dir = trailingslashit(dirname($orig));
    $meta = wp_get_attachment_metadata($id);
    $uit = array($orig);
    if (!empty($meta['original_image'])) {
        $uit[] = $dir . $meta['original_image'];
    }
    foreach ((array) ($meta['sizes'] ?? array()) as $s) {
        if (!empty($s['file'])) {
            $uit[] = $dir . $s['file'];
        }
    }
    return array_values(array_unique(array_filter($uit, 'file_exists')));
}

add_action('rest_api_init', function () {
    if (!dtw_fp_aan()) {
        return;
    }
    register_rest_route('dtw/v1', '/foto-profiel', array(
        'methods' => array('GET', 'POST'),
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback' => function (WP_REST_Request $req) {
            $id = (int) $req->get_param('id');
            $doe = $req->get_method() === 'POST' && (bool) $req->get_param('doe');
            $pad = (string) $req->get_param('pad');
            // productie: de zware versies in 2026/07 staan daar zonder bijlage; alleen deze twee foto's mogen op pad
            if (!$id && preg_match('#^2026/07/GWH_(Diana_6700_ESG_alu_266588_01|Hera_9000_Kombi_schwarz_261815_1)(-\d+x\d+|-scaled)?\.jpg$#', $pad)) {
                $up = wp_upload_dir();
                $f = trailingslashit($up['basedir']) . $pad;
                if (!file_exists($f) || !class_exists('Imagick')) {
                    return new WP_REST_Response(array('ok' => false, 'reden' => 'bestand of Imagick ontbreekt'), 404);
                }
                $voor = filesize($f);
                $rij = array('bestand' => $pad, 'voor' => $voor);
                $im = new Imagick($f);
                $rij['icc'] = in_array('icc', $im->getImageProfiles('icc', false), true) ? strlen($im->getImageProfile('icc')) : 0;
                if ($doe && $rij['icc'] > 0) {
                    $backup = trailingslashit($up['basedir']) . 'dtw-foto-backup/';
                    wp_mkdir_p($backup);
                    if (!file_exists($backup . basename($f))) {
                        copy($f, $backup . basename($f));
                    }
                    $im->profileImage('icc', dtw_fp_srgb());
                    $im->stripImage();
                    $q = (int) $im->getImageCompressionQuality();
                    $im->setImageCompressionQuality($q > 0 ? min($q, 90) : 85);
                    $im->writeImage($f);
                    clearstatcache(true, $f);
                    $rij['na'] = filesize($f);
                }
                $im->clear();
                return array('ok' => true, 'doe' => $doe, 'bestanden' => array($rij));
            }
            if (!$id || get_post_type($id) !== 'attachment') {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'geen bijlage'), 400);
            }
            if (!class_exists('Imagick')) {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'Imagick ontbreekt op de server'), 500);
            }
            $up = wp_upload_dir();
            $backup = trailingslashit($up['basedir']) . 'dtw-foto-backup/';
            $res = array();
            foreach (dtw_fp_bestanden($id) as $f) {
                $voor = filesize($f);
                $rij = array('bestand' => basename($f), 'voor' => $voor);
                try {
                    $im = new Imagick($f);
                    $profielen = $im->getImageProfiles('icc', false);
                    $rij['icc'] = in_array('icc', $profielen, true) ? strlen($im->getImageProfile('icc')) : 0;
                    $rij['kwaliteit'] = $im->getImageCompressionQuality();
                    if ($doe) {
                        if (!is_dir($backup)) {
                            wp_mkdir_p($backup);
                        }
                        $kopie = $backup . $id . '-' . basename($f);
                        if (!file_exists($kopie)) {
                            copy($f, $kopie);
                        }
                        if ($rij['icc'] > 0) {
                            $im->profileImage('icc', dtw_fp_srgb());
                        }
                        $im->stripImage();
                        $q = (int) $rij['kwaliteit'];
                        $im->setImageCompressionQuality($q > 0 ? min($q, 90) : 85);
                        $im->writeImage($f);
                        clearstatcache(true, $f);
                        $rij['na'] = filesize($f);
                    }
                    $im->clear();
                } catch (Exception $e) {
                    $rij['fout'] = $e->getMessage();
                }
                $res[] = $rij;
            }
            return array('ok' => true, 'id' => $id, 'doe' => $doe, 'bestanden' => $res);
        },
    ));
});

/**
 * POST /wp-json/dtw/v1/media-vervang {"id":<bijlage>,"b64":"<jpg>"} : vervangt het bestand van een bijlage onder dezelfde naam
 * (eerst een kopie naar uploads/dtw-foto-backup/) en maakt de kleinere formaten opnieuw. Voor de kalenderbeelden met het nieuwe logo (30-11).
 */
add_action('rest_api_init', function () {
    if (!dtw_fp_aan()) {
        return;
    }
    register_rest_route('dtw/v1', '/media-vervang', array(
        'methods' => 'POST',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback' => function (WP_REST_Request $req) {
            $id = (int) $req->get_param('id');
            $data = base64_decode((string) $req->get_param('b64'), true);
            $pad = (string) $req->get_param('pad');
            if (!$id && $data && preg_match('#^2026/11/dtw-kalender-[a-z]+-1024x683\.jpg$#', $pad)) {
                // productie: alleen de losse 1024-versies van de kalenderbeelden bestaan daar, zonder bijlage
                $info = @getimagesizefromstring($data);
                $up = wp_upload_dir();
                $f = trailingslashit($up['basedir']) . $pad;
                if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] !== 1024 || $info[1] !== 683 || !file_exists($f)) {
                    return new WP_REST_Response(array('ok' => false, 'reden' => 'geen jpg van 1024x683 of bestand bestaat niet'), 400);
                }
                $backup = trailingslashit($up['basedir']) . 'dtw-foto-backup/';
                wp_mkdir_p($backup);
                if (!file_exists($backup . basename($f))) {
                    copy($f, $backup . basename($f));
                }
                $voor = filesize($f);
                file_put_contents($f, $data);
                clearstatcache(true, $f);
                return array('ok' => true, 'pad' => $pad, 'voor' => $voor, 'na' => filesize($f));
            }
            if (!$id || get_post_type($id) !== 'attachment' || !$data) {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'geen bijlage of geen beeld'), 400);
            }
            $info = @getimagesizefromstring($data);
            if (!$info || $info[2] !== IMAGETYPE_JPEG) {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'geen jpg'), 400);
            }
            $f = get_attached_file($id);
            if (!$f || !file_exists($f) || !preg_match('/\.jpe?g$/i', $f)) {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'bestand niet gevonden of geen jpg'), 400);
            }
            $up = wp_upload_dir();
            $backup = trailingslashit($up['basedir']) . 'dtw-foto-backup/';
            wp_mkdir_p($backup);
            $kopie = $backup . $id . '-' . basename($f);
            if (!file_exists($kopie)) {
                copy($f, $kopie);
            }
            $voor = filesize($f);
            file_put_contents($f, $data);
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $meta = wp_generate_attachment_metadata($id, $f);
            wp_update_attachment_metadata($id, $meta);
            clearstatcache(true, $f);
            return array('ok' => true, 'id' => $id, 'bestand' => basename($f), 'voor' => $voor, 'na' => filesize($f),
                         'maat' => array($info[0], $info[1]), 'formaten' => array_keys((array) ($meta['sizes'] ?? array())));
        },
    ));
});