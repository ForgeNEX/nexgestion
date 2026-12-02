class PortalKnowledgePage {
  const PortalKnowledgePage({
    required this.id,
    required this.title,
    required this.summary,
    required this.bookTitle,
    required this.articleTitle,
  });

  final int id;
  final String title;
  final String summary;
  final String bookTitle;
  final String articleTitle;

  factory PortalKnowledgePage.fromJson(Map<String, dynamic> json) =>
      PortalKnowledgePage(
        id: int.tryParse('${json['id'] ?? ''}') ?? 0,
        title: '${json['title'] ?? 'Página'}',
        summary: '${json['summary'] ?? ''}',
        bookTitle: '${json['book_title'] ?? ''}',
        articleTitle: '${json['article_title'] ?? ''}',
      );
}
