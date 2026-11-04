import 'dart:convert';
import 'dart:io';

import 'models.dart';

/// Reads the Coinbase US BTC perpetual-style future from Coinbase's public market data (no key).
class PerpMarket {
  static const productId = 'BIP-20DEC30-CDE';
  static const _base = 'https://api.coinbase.com/api/v3/brokerage/market';

  static Future<PerpSnapshot> fetch() async {
    final product = await _getJson('$_base/products/$productId');
    final book = await _getJson('$_base/product_book?product_id=$productId&limit=1');
    final pricebook = book['pricebook'] as Map<String, dynamic>? ?? const {};
    final bids = pricebook['bids'] as List? ?? const [];
    final asks = pricebook['asks'] as List? ?? const [];
    if (bids.isEmpty || asks.isEmpty) {
      throw const HttpException('No prices in the order book');
    }
    final details = product['future_product_details'] as Map<String, dynamic>? ?? const {};
    double? num(dynamic v) => v == null || v == '' ? null : double.tryParse(v.toString());
    return PerpSnapshot(
      name: product['display_name'] as String? ?? productId,
      price: num(product['price']) ?? 0,
      bid: num((bids.first as Map)['price']) ?? 0,
      ask: num((asks.first as Map)['price']) ?? 0,
      contractSize: num(details['contract_size']) ?? 0,
      fundingRate: num(details['funding_rate']),
      openInterest: num(details['open_interest']),
      fetchedAt: DateTime.now(),
    );
  }

  static Future<Map<String, dynamic>> _getJson(String url) async {
    final client = HttpClient()..connectionTimeout = const Duration(seconds: 8);
    try {
      final req = await client.getUrl(Uri.parse(url));
      req.headers.set(HttpHeaders.acceptHeader, 'application/json');
      final res = await req.close().timeout(const Duration(seconds: 8));
      final body = await res.transform(utf8.decoder).join();
      if (res.statusCode != 200) {
        throw HttpException('Coinbase returned ${res.statusCode}');
      }
      return jsonDecode(body) as Map<String, dynamic>;
    } finally {
      client.close();
    }
  }
}
