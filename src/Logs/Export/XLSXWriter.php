<?php
/**
 * Lightweight pure-PHP OOXML XLSX spreadsheet writer using ZipArchive.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates valid `.xlsx` workbooks without external PHP vendor libraries.
 */
class XLSXWriter {

	/**
	 * Write rows to an XLSX file path.
	 *
	 * @param string               $filepath Target output path.
	 * @param string[]             $headers  Column headers.
	 * @param array<int, string[]> $rows     Data rows.
	 * @param string               $sheet_name Worksheet title.
	 *
	 * @return bool
	 */
	public static function write( string $filepath, array $headers, array $rows, string $sheet_name = 'CoreSMTP' ): bool {
		if ( ! class_exists( '\\ZipArchive' ) ) {
			return false;
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $filepath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return false;
		}

		$all_rows = array_merge( [ $headers ], $rows );

		$zip->addFromString(
			'[Content_Types].xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>'
		);

		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>'
		);

		$zip->addFromString(
			'xl/_rels/workbook.xml.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>'
		);

		$safe_sheet = htmlspecialchars( substr( $sheet_name, 0, 31 ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$zip->addFromString(
			'xl/workbook.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . $safe_sheet . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>'
		);

		$zip->addFromString(
			'xl/styles.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
			. '<borders count="1"><border/></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
			. '</styleSheet>'
		);

		$sheet_xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

		foreach ( $all_rows as $r_idx => $row ) {
			$row_num    = $r_idx + 1;
			$style_attr = 0 === $r_idx ? ' s="1"' : '';
			$sheet_xml .= "<row r=\"{$row_num}\">";
			foreach ( array_values( $row ) as $c_idx => $val ) {
				$col_ref    = self::col_letter( $c_idx ) . $row_num;
				$escaped    = htmlspecialchars( self::strip_invalid_xml( (string) $val ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
				$sheet_xml .= "<c r=\"{$col_ref}\" t=\"inlineStr\"{$style_attr}><is><t>{$escaped}</t></is></c>";
			}
			$sheet_xml .= '</row>';
		}

		$sheet_xml .= '</sheetData></worksheet>';
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet_xml );

		return $zip->close();
	}

	private static function col_letter( int $index ): string {
		$letter = '';
		while ( $index >= 0 ) {
			$letter = chr( 65 + ( $index % 26 ) ) . $letter;
			$index  = intdiv( $index, 26 ) - 1;
		}
		return $letter;
	}

	private static function strip_invalid_xml( string $str ): string {
		return (string) preg_replace( '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $str );
	}
}
