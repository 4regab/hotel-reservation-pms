-- Cleaning tasks follow the room's status.
-- Before this file a cleaning task was made only when a room was released after check-out. A room marked dirty or
-- started cleaning by hand had no task, so it never showed on the task board or in the housekeeping counts.

-- Set a room's readiness and bump its version. For CLEANING, the room's open cleaning tasks go to IN_PROGRESS under @assignee.
-- A room that becomes DIRTY or CLEANING with no live task gets one (OPEN when dirty, IN_PROGRESS under @assignee when cleaning).
CREATE OR ALTER PROCEDURE dbo.usp_roomops_setRoomStatus
  @room_id   NCHAR(36),
  @readiness NVARCHAR(14),
  @assignee  NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.room SET readiness = @readiness, version = version + 1 WHERE room_id = @room_id;
  IF @readiness = N'CLEANING'
    UPDATE dbo.cleaning_task SET status = N'IN_PROGRESS', assignee = @assignee WHERE room_id = @room_id AND status = N'OPEN';
  IF @readiness IN (N'DIRTY', N'CLEANING')
     AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task WHERE room_id = @room_id AND status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'))
    INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
    VALUES (LOWER(CONVERT(NCHAR(36), NEWID())), @room_id,
            CASE WHEN @readiness = N'CLEANING' THEN @assignee END,
            CASE WHEN @readiness = N'CLEANING' THEN N'IN_PROGRESS' ELSE N'OPEN' END,
            DATETRUNC(SECOND, SYSUTCDATETIME()));
END;
GO

-- The cleaner reports the task clean: status CLEANED. A task nobody has claimed yet is claimed by @assignee.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_markTaskCleaned
  @task_id  NCHAR(36),
  @assignee NCHAR(36) = NULL
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.cleaning_task
     SET status = N'CLEANED', cleaned_at = DATETRUNC(SECOND, SYSUTCDATETIME()), assignee = COALESCE(assignee, @assignee)
   WHERE task_id = @task_id;
END;
GO

-- Rooms that are already DIRTY or CLEANING with no live task (marked by hand before this change) get one now.
INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
SELECT LOWER(CONVERT(NCHAR(36), NEWID())), r.room_id, NULL,
       CASE WHEN r.readiness = N'CLEANING' THEN N'IN_PROGRESS' ELSE N'OPEN' END,
       DATETRUNC(SECOND, SYSUTCDATETIME())
  FROM dbo.room r
 WHERE r.readiness IN (N'DIRTY', N'CLEANING')
   AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task t WHERE t.room_id = r.room_id AND t.status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'));
GO
