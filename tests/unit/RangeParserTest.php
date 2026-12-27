<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\RangeParser;

final class RangeParserTest extends TestCase {

	public function test_parses_crlf_separated_lines(): void {
		$body = "1E4C9B93F3F0682250B6CF8331B7EE68FD8:10434004\r\n00D4F6E8FA6EECAD2A3AA415EEC418D38EC:2\r\n";

		$this->assertSame(
			[
				'1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 10434004,
				'00D4F6E8FA6EECAD2A3AA415EEC418D38EC' => 2,
			],
			RangeParser::parse( $body )
		);
	}

	public function test_accepts_lf_and_cr_line_endings_and_surrounding_whitespace(): void {
		$body = "  1E4C9B93F3F0682250B6CF8331B7EE68FD8:3 \n00D4F6E8FA6EECAD2A3AA415EEC418D38EC:2\r011053FD0102E94D6AE2F8B83D76FAF94F6:1";

		$this->assertCount( 3, RangeParser::parse( $body ) );
	}

	public function test_normalises_suffixes_to_upper_case(): void {
		$parsed = RangeParser::parse( "1e4c9b93f3f0682250b6cf8331b7ee68fd8:7\r\n" );

		$this->assertSame( [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 7 ], $parsed );
	}

	public function test_keeps_padding_lines_with_a_zero_count(): void {
		$body   = "1E4C9B93F3F0682250B6CF8331B7EE68FD8:5\r\nAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA:0\r\n";
		$parsed = RangeParser::parse( $body );

		$this->assertSame( 0, $parsed['AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'] );
		$this->assertSame( 5, $parsed['1E4C9B93F3F0682250B6CF8331B7EE68FD8'] );
	}

	public function test_without_padding_drops_zero_counts(): void {
		$range = [
			'1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 5,
			'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' => 0,
		];

		$this->assertSame( [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 5 ], RangeParser::without_padding( $range ) );
	}

	/**
	 * @dataProvider malformed_lines
	 */
	public function test_skips_malformed_lines( string $line ): void {
		$this->assertSame( [], RangeParser::parse( $line ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function malformed_lines(): array {
		return [
			'suffix too short'     => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD:3' ],
			'suffix too long'      => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD88:3' ],
			'non hex characters'   => [ 'ZE4C9B93F3F0682250B6CF8331B7EE68FD8:3' ],
			'missing count'        => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8' ],
			'empty count'          => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8:' ],
			'negative count'       => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8:-3' ],
			'decimal count'        => [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8:3.5' ],
			'full 40 char hash'    => [ '5BAA61E4C9B93F3F0682250B6CF8331B7EE68FD8:3' ],
			'html error page'      => [ '<html><body>Service Unavailable</body></html>' ],
			'json'                 => [ '{"error":"rate limited"}' ],
			'only whitespace'      => [ " \r\n \n" ],
		];
	}

	public function test_mixed_valid_and_invalid_lines_keep_only_valid_ones(): void {
		$body = "garbage\r\n1E4C9B93F3F0682250B6CF8331B7EE68FD8:9\r\n<br>\r\n";

		$this->assertSame( [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 9 ], RangeParser::parse( $body ) );
	}

	public function test_duplicate_suffix_keeps_highest_count(): void {
		$body = "1E4C9B93F3F0682250B6CF8331B7EE68FD8:2\r\n1e4c9b93f3f0682250b6cf8331b7ee68fd8:40\r\n1E4C9B93F3F0682250B6CF8331B7EE68FD8:0\r\n";

		$this->assertSame( [ '1E4C9B93F3F0682250B6CF8331B7EE68FD8' => 40 ], RangeParser::parse( $body ) );
	}

	public function test_empty_body_yields_empty_range(): void {
		$this->assertSame( [], RangeParser::parse( '' ) );
	}
}
