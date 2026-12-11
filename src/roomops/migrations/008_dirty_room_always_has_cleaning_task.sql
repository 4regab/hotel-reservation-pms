-- A room that is DIRTY or CLEANING always has exactly one live cleaning task (OPEN, IN_PROGRESS or CLEANED), so it can always get back to READY.
-- Before, setting a room DIRTY by hand (READY, OUT_OF_SERVICE or CLEANING to DIRTY) made no task, or left a task that was
-- already being worked on. The task could then be finished and inspected while the room stayed DIRTY, and nothing could ever make it READY.
-- Re-runnable: every object uses CREATE OR ALTER, the repair steps only touch rooms that are wrong, and the index is created once.

-- Repair rooms that are already stuck.
-- 1. A DIRTY room whose task was started or finished goes back to waiting: the room is not clean, so the cleaning starts again.
UPDATE dbo.cleaning_task SET status = N'OPEN', assignee = NULL, cleaned_at = NULL
 WHERE status IN (N'IN_PROGRESS', N'CLEANED') AND room_id IN (SELECT room_id FROM dbo.room WHERE readiness = N'DIRTY');
GO
-- 2. A CLEANING room with no live task goes back to DIRTY.
UPDATE dbo.room SET readiness = N'DIRTY', version = version + 1
 WHERE readiness = N'CLEANING'
   AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task t WHERE t.room_id = room.room_id AND t.status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'));
GO
-- 3. A DIRTY room with no live task gets one OPEN task.
INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
SELECT LOWER(CONVERT(NCHAR(36), NEWID())), r.room_id, NULL, N'OPEN', DATETRUNC(SECOND, SYSUTCDATETIME())
  FROM dbo.room r
 WHERE r.readiness = N'DIRTY'
   AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task t WHERE t.room_id = r.room_id AND t.status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'));
GO
-- 4. Two live tasks for one room: keep the oldest, drop the extra OPEN ones (any other duplicate makes the index below fail, on purpose).
WITH live AS (
  SELECT task_id, status, ROW_NUMBER() OVER (PARTITION BY room_id ORDER BY created_at, task_id) AS n
    FROM dbo.cleaning_task WHERE status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED')
)
DELETE FROM dbo.cleaning_task WHERE task_id IN (SELECT task_id FROM live WHERE n > 1 AND status = N'OPEN');
GO

-- The rule itself: one live task per room, enforced by the database.
CREATE UNIQUE INDEX uq_cleaning_task_live ON dbo.cleaning_task (room_id) WHERE status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED');
GO

-- Set a room's readiness and bump its version.
--  DIRTY    : a task someone had started or finished goes back to OPEN (the room is not clean), and a room with no live task gets one.
--  CLEANING : the room's OPEN task goes to IN_PROGRESS under @assignee (a task is made first if the room has none).
-- @task_id is the id for a task made here. The caller holds the room lock, so two callers cannot both make one.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_setRoomStatus
  @room_id   NCHAR(36),
  @readiness NVARCHAR(14),
  @assignee  NCHAR(36),
  @task_id   NCHAR(36) = NULL
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.room SET readiness = @readiness, version = version + 1 WHERE room_id = @room_id;
  IF @readiness = N'DIRTY'
    UPDATE dbo.cleaning_task SET status = N'OPEN', assignee = NULL, cleaned_at = NULL WHERE room_id = @room_id AND status IN (N'IN_PROGRESS', N'CLEANED');
  IF @readiness IN (N'DIRTY', N'CLEANING')
     AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task WHERE room_id = @room_id AND status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'))
    INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
    VALUES (COALESCE(@task_id, LOWER(CONVERT(NCHAR(36), NEWID()))), @room_id, NULL, N'OPEN', DATETRUNC(SECOND, SYSUTCDATETIME()));
  IF @readiness = N'CLEANING'
    UPDATE dbo.cleaning_task SET status = N'IN_PROGRESS', assignee = @assignee WHERE room_id = @room_id AND status = N'OPEN';
END;
GO

-- A room left DIRTY after check-out gets an OPEN cleaning task (none is added when the room already has a live one).
CREATE OR ALTER PROCEDURE dbo.usp_roomops_releaseRoom
  @room_id NCHAR(36),
  @task_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.room SET readiness = N'DIRTY', version = version + 1 WHERE room_id = @room_id;
  IF NOT EXISTS (SELECT 1 FROM dbo.cleaning_task WHERE room_id = @room_id AND status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'))
    INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
    VALUES (@task_id, @room_id, NULL, N'OPEN', DATETRUNC(SECOND, SYSUTCDATETIME()));
END;
GO

-- Inspection passed: the task is DONE and the room, if it is CLEANING, becomes READY. Only a task the cleaner finished can be inspected.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_inspectTask
  @task_id      NCHAR(36),
  @room_id      NCHAR(36),
  @inspected_by NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.cleaning_task SET status = N'DONE', completed_at = DATETRUNC(SECOND, SYSUTCDATETIME()), inspected_by = @inspected_by
   WHERE task_id = @task_id AND status = N'CLEANED';
  IF @@ROWCOUNT > 0
    UPDATE dbo.room SET readiness = N'READY', version = version + 1 WHERE room_id = @room_id AND readiness = N'CLEANING';
END;
GO
