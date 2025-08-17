# Real-time Features Documentation

## Study Room Real-time Updates

### Task Status Updates
```php
// When a task is completed, all room members receive:
{
    "event": "TaskStatusUpdated",
    "data": {
        "task_id": 123,
        "status": "completed",
        "updated_by": {
            "id": 1,
            "name": "John Doe"
        },
        "color": "#ff5733", // Unique color based on completer
        "updated_at": "2025-08-17T15:30:00Z"
    }
}
```

### Member Join Notifications
```php
// When a new member joins, others receive:
{
    "event": "RoomMemberJoined",
    "data": {
        "user": {
            "id": 2,
            "name": "Jane Smith",
            "avatar": "avatar_url"
        },
        "joined_at": "2025-08-17T15:30:00Z"
    }
}
```

### Real-time Chat Messages
```php
// When a message is sent, members receive:
{
    "event": "RoomMessageSent",
    "data": {
        "id": 456,
        "message": "Hello everyone!",
        "user": {
            "id": 1,
            "name": "John Doe",
            "avatar": "avatar_url"
        },
        "sent_at": "2025-08-17T15:30:00Z"
    }
}
```

## Setup Requirements

1. Redis Server:
```env
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null
```

2. Laravel Reverb WebSocket Server:
```env
REVERB_APP_ID=studytrack
REVERB_APP_KEY=your_app_key
REVERB_APP_SECRET=your_app_secret
```

## Channel Authorization

Study room channels are presence channels that require authentication:
```php
// Channel name format:
study-room.{roomId}

// Example:
study-room.123
```

## Usage Example

1. Join a study room channel:
```javascript
Echo.join(`study-room.${roomId}`)
    .here((users) => {
        // Current room members
    })
    .joining((user) => {
        // Member joined
    })
    .leaving((user) => {
        // Member left
    })
    .listen('TaskStatusUpdated', (e) => {
        // Task was updated
    })
    .listen('RoomMessageSent', (e) => {
        // New message received
    });
```

2. Send a message:
```php
POST /api/rooms/{room}/messages
{
    "message": "Hello everyone!"
}
```

3. Complete a task:
```php
POST /api/rooms/{room}/tasks/{task}/complete
```
