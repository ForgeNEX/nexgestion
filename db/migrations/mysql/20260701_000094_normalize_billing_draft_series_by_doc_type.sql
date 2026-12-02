UPDATE billing_invoices
SET series_code = CASE
    WHEN payload_json LIKE '%"doc_type":"FACTURA PROFORMA"%' THEN 'BO-PRO'
    WHEN payload_json LIKE '%"doc_type":"RECTIFICATIVA"%' THEN 'BO-REC'
    WHEN payload_json LIKE '%"doc_type":"ALBARAN"%' THEN 'BO-ALB'
    WHEN payload_json LIKE '%"doc_type":"PRESUPUESTO"%' THEN 'BO-PRE'
    ELSE 'BO-FAC'
END
WHERE status = 'draft'
  AND (
      series_code IN ('BO', 'FAC', 'ALB', 'REC', 'PRO', 'PRE', 'A')
      OR series_code NOT LIKE 'BO-%'
  );

