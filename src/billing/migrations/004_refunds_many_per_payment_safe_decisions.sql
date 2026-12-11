-- Refunds: several per payment (never more than the payment in total), and one decision per refund even when two managers act at once.
-- Before: the table allowed one refund row per payment, so a partial or rejected manual refund made the cancellation refund vanish.
-- Before: approval and completion were two steps with no claim in between, so two managers could both approve and send RefundCompleted twice.
-- Re-runnable: every object uses CREATE OR ALTER, and the schema steps check first.

IF EXISTS (SELECT 1 FROM sys.key_constraints WHERE name = N'uq_refund_payment' AND parent_object_id = OBJECT_ID(N'dbo.refund'))
  ALTER TABLE dbo.refund DROP CONSTRAINT uq_refund_payment;
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'ix_refund_payment' AND object_id = OBJECT_ID(N'dbo.refund'))
  CREATE INDEX ix_refund_payment ON dbo.refund (payment_id, status);
GO

-- Creates a refund request when the live refunds of the payment (REQUESTED or COMPLETED) plus this amount stay within the payment.
-- Locks the payment row first, so two requests for one payment run one after the other. The caller must hold a transaction.
-- One row back: inserted (1 or 0) and remaining_minor, what can still be refunded on the payment after this call.
CREATE OR ALTER PROCEDURE dbo.usp_refund_request
  @refund_id    NCHAR(36),
  @payment_id   NCHAR(36),
  @amount_minor BIGINT,
  @requested_by NVARCHAR(64),
  @reason       NVARCHAR(40)
AS
BEGIN
  SET NOCOUNT ON;
  DECLARE @paid BIGINT, @live BIGINT, @inserted BIT = 0;
  SELECT @paid = amount_minor FROM dbo.payment WITH (UPDLOCK, ROWLOCK) WHERE payment_id = @payment_id AND status = N'CAPTURED';
  SELECT @live = COALESCE(SUM(amount_minor), 0) FROM dbo.refund WHERE payment_id = @payment_id AND status IN (N'REQUESTED', N'COMPLETED');
  IF @paid IS NOT NULL AND @amount_minor > 0 AND @live + @amount_minor <= @paid
  BEGIN
    INSERT INTO dbo.refund (refund_id, payment_id, amount_minor, approval, status, requested_by, reason, created_at)
    VALUES (@refund_id, @payment_id, @amount_minor, N'PENDING', N'REQUESTED', @requested_by, @reason, DATETRUNC(SECOND, SYSUTCDATETIME()));
    SET @live = @live + @amount_minor;
    SET @inserted = 1;
  END;
  SELECT @inserted AS inserted, COALESCE(@paid, 0) - @live AS remaining_minor;
END;
GO

-- The captured payments of a reservation that can still be refunded, oldest first, with what is left on each. Locks them. The caller must hold a transaction.
CREATE OR ALTER PROCEDURE dbo.usp_payment_lockRefundable
  @reservation_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  SELECT p.payment_id,
         p.amount_minor - COALESCE((SELECT SUM(r.amount_minor) FROM dbo.refund r WHERE r.payment_id = p.payment_id AND r.status IN (N'REQUESTED', N'COMPLETED')), 0) AS remaining_minor
    FROM dbo.payment p WITH (UPDLOCK, ROWLOCK)
   WHERE p.reservation_id = @reservation_id AND p.status = N'CAPTURED'
   ORDER BY p.created_at, p.payment_id;
END;
GO

-- The old "which refund is on this payment" lookup answered for one refund per payment. Nothing uses it any more.
IF OBJECT_ID(N'dbo.usp_refund_getByPayment', N'P') IS NOT NULL DROP PROCEDURE dbo.usp_refund_getByPayment;
GO

-- Locks a refund and returns it with its payment details, for approval. No row when unknown.
CREATE OR ALTER PROCEDURE dbo.usp_refund_getForApproval
  @refund_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  SELECT r.refund_id, r.amount_minor, r.status, r.approval, r.requested_by, p.provider_payment_id, p.reservation_id, p.payment_id, p.currency
    FROM refund r WITH (UPDLOCK, ROWLOCK)
    JOIN payment p ON p.payment_id = r.payment_id
   WHERE r.refund_id = @refund_id;
END;
GO

-- Locks a refund and returns who requested it and its status and approval, for a reject decision. No row when unknown.
CREATE OR ALTER PROCEDURE dbo.usp_refund_getForUpdate
  @refund_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  SELECT requested_by, status, approval
    FROM refund WITH (UPDLOCK, ROWLOCK)
   WHERE refund_id = @refund_id;
END;
GO

-- A manager takes the refund: approval PENDING -> APPROVED. Only one caller can win. Returns affected = 0 when it was not waiting for a decision.
CREATE OR ALTER PROCEDURE dbo.usp_refund_approve
  @refund_id   NCHAR(36),
  @approved_by NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE refund SET approval = N'APPROVED', approved_by = @approved_by
   WHERE refund_id = @refund_id AND status = N'REQUESTED' AND approval = N'PENDING';
  SELECT @@ROWCOUNT AS affected;
END;
GO

-- Gives the approval back (APPROVED -> PENDING) when the provider did not accept the refund, so a manager can try again.
CREATE OR ALTER PROCEDURE dbo.usp_refund_releaseApproval
  @refund_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE refund SET approval = N'PENDING', approved_by = NULL
   WHERE refund_id = @refund_id AND status = N'REQUESTED' AND approval = N'APPROVED';
  SELECT @@ROWCOUNT AS affected;
END;
GO

-- Marks an approved refund as completed. Returns affected = 1 only for the call that completed it (once only).
CREATE OR ALTER PROCEDURE dbo.usp_refund_complete
  @refund_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE refund
     SET status = N'COMPLETED', completed_at = DATETRUNC(SECOND, SYSUTCDATETIME())
   WHERE refund_id = @refund_id AND status = N'REQUESTED' AND approval = N'APPROVED';
  SELECT @@ROWCOUNT AS affected;
END;
GO

-- Marks a refund that is still waiting for a decision as rejected, with the manager's note. Returns affected = 0 when it is no longer waiting.
CREATE OR ALTER PROCEDURE dbo.usp_refund_reject
  @refund_id   NCHAR(36),
  @approved_by NCHAR(36),
  @note        NVARCHAR(200)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE refund
     SET approval = N'REJECTED', status = N'REJECTED', approved_by = @approved_by, decision_note = @note
   WHERE refund_id = @refund_id AND status = N'REQUESTED' AND approval = N'PENDING';
  SELECT @@ROWCOUNT AS affected;
END;
GO

-- Payment list for a date range (Manila days), newest first, at most 300 rows.
-- @reconciled: '0' = captured and not yet reconciled, '1' = reconciled, NULL = any.  @status: 'REVIEW' = only payments in review, NULL = any.
-- refundStatus is the state of the payment's refunds: REQUESTED while one is waiting, else COMPLETED if one was sent, else REJECTED. NULL when it has none.
CREATE OR ALTER PROCEDURE dbo.usp_payment_list
  @from_date  DATE,
  @to_date    DATE,
  @reconciled NCHAR(1)     = NULL,
  @status     NVARCHAR(8)  = NULL
AS
BEGIN
  SET NOCOUNT ON;
  SELECT TOP (300) p.payment_id AS paymentId, p.reservation_id AS reservationId, p.provider, p.method,
         p.provider_payment_id AS providerPaymentId, p.amount_minor AS amountMinor, p.currency, p.status,
         p.created_at AS createdAt, p.reconciled_at AS reconciledAt, p.day_manila AS day,
         (SELECT TOP (1) r.status FROM refund r WHERE r.payment_id = p.payment_id
           ORDER BY CASE r.status WHEN N'REQUESTED' THEN 0 WHEN N'COMPLETED' THEN 1 ELSE 2 END, r.created_at DESC) AS refundStatus
    FROM vw_Payment p
   WHERE p.day_manila BETWEEN @from_date AND @to_date
     AND (@reconciled IS NULL
          OR (@reconciled = N'0' AND p.reconciled_at IS NULL AND p.status = N'CAPTURED')
          OR (@reconciled = N'1' AND p.reconciled_at IS NOT NULL))
     AND (@status IS NULL OR p.status = @status)
   ORDER BY p.created_at DESC;
END;
GO
