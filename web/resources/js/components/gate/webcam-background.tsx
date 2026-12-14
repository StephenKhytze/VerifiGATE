import {memo, useState, useEffect} from 'react';
import { usePage } from '@inertiajs/react';

const WebcamBackground = memo(() => {
    const gate_token = import.meta.env.VITE_GATE_TOKEN;
    const {url, component} = usePage()
    
    const [streamUrl, setStreamUrl] = useState<string | null>(null);

    useEffect(() => {
        setStreamUrl(`http://localhost:8002/video_feed?t=${Date.now()}&token=${gate_token}`)
    }, []);

    const isScreen = url.startsWith("/gate/screen");
    const isGuard = url.startsWith("/gate/guard");
    if (!streamUrl) {
        return <div className='absolute inset-0 w-full h-full bg-black z-0'></div>
    }
    return (
        <img
            src={streamUrl}
            alt='Student-facing Monitor Cam'
            className={`absolute inset-0 w-full h-full z-0 ${isScreen ? "-scale-x-100" : ""} ${isGuard ? "object-contain" : "object-cover"}`}
        />
    );
}, () => true)

export default WebcamBackground